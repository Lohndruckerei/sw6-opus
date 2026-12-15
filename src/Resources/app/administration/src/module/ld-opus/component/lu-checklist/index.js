import { formatDateTime } from '../../../../ld-admin-design/format';

/** Ab so vielen Motiv-Zeilen klappt die Gruppe ein (Mensura erlaubt bis 1.000 Motive). */
const MOTIF_COLLAPSE = 12;

const DRAFT_PREFIX = 'ld-opus.checklist.';

/** Haken eines Schritts verwerfen (nach „Fertig“ oder Halt); sessionStorage kann fehlen oder gesperrt sein. */
export function clearChecklistDraft(stepId) {
    try {
        window.sessionStorage.removeItem(DRAFT_PREFIX + stepId);
    } catch {
        // ohne Speicher gibt es nichts zu löschen
    }
}

/**
 * 0.11 (N9): Prüfliste eines Schritts (step.checklist, admin-job.schema.json#/$defs/stepChecklist).
 * - mode „check“ (Fertig-Dialog): Haken je Punkt, bei Stückzahl je Motiv eine Zeile und „alle Motive abhaken“; je Punkt
 *   „Abweichung“ (Ereignis deviate mit den Schlüsseln). Die Haken liegen nur im Gerät, je Schritt in sessionStorage,
 *   damit ein versehentliches Neuladen sie nicht verliert; verbindlich ist das „Fertig“.
 * - mode „result“ (Akte): Ergebnis mit ok/abweichend/offen, wer und wann; bei Abweichung der Umleit-Vorschlag
 *   (Ereignis reroute mit rerouteHint).
 * - mode „overview“ (Testtag 15.12., A9, Verpackung): nur die Sollwerte als Übersicht, keine Haken; abgeschlossen wird mit
 *   einem Knopf „Alles geprüft“ im Fertig-Dialog.
 * Sollwert, Herkunft („aus Druck · Mimaki A“) und Motiv kommen fertig vom Server.
 */
export default {
    template: `
<div class="lu-checklist" :class="'lu-checklist--' + mode">
    <p v-if="mode === 'check'" class="ldd-muted lu-checklist__intro">
        {{ $tc(checklist.required ? 'ld-opus.checklist.introRequired' : 'ld-opus.checklist.introOptional') }}
    </p>
    <p v-else-if="mode === 'overview'" class="ldd-muted lu-checklist__intro">
        {{ $tc('ld-opus.checklist.introOverview') }}
    </p>
    <p v-else-if="checklist.checkedAt" class="ldd-muted lu-checklist__intro">
        {{ $tc('ld-opus.checklist.checkedBy', 0, { name: checklist.checkedBy ? checklist.checkedBy.name : '–', time: formatDateTime(checklist.checkedAt, { short: true }) }) }}
    </p>

    <template v-for="group in groups" :key="group.key">
        <div v-if="group.motifs" class="lu-checklist__motifs">
            <div class="lu-checklist__motifs-head">
                <strong>{{ $tc('ld-opus.checklist.motifs', group.items.length, { n: group.items.length, label: group.label }) }}</strong>
                <ldd-status v-if="mode === 'check'" :state="groupDone(group) ? 'ok' : 'off'"
                    :label="$tc('ld-opus.checklist.motifsChecked', 0, { done: groupCount(group), n: group.items.length })" />
                <mt-button v-if="mode === 'check' && !disabled" variant="secondary" size="small" @click="toggleGroup(group)">
                    <mt-icon :name="groupDone(group) ? 'regular-times-s' : 'regular-checkmark-s'" size="14px" />
                    {{ $tc(groupDone(group) ? 'ld-opus.checklist.uncheckAll' : 'ld-opus.checklist.checkAll') }}
                </mt-button>
            </div>
            <details v-if="group.items.length > collapseAt" class="lu-checklist__more">
                <summary>{{ $tc('ld-opus.checklist.showMotifs', group.items.length, { n: group.items.length }) }}</summary>
                <ul class="lu-checklist__list">
                    <li v-for="item in group.items" :key="item.key" class="lu-checklist__item" :class="itemClass(item)">
                        <lu-checklist-row :can-reroute="canReroute" :item="item" :mode="mode" :checked="isChecked(item)" :disabled="disabled"
                            @toggle="toggle(item, $event)" @deviate="$emit('deviate', [item.key])" @reroute="$emit('reroute', $event)" />
                    </li>
                </ul>
            </details>
            <ul v-else class="lu-checklist__list">
                <li v-for="item in group.items" :key="item.key" class="lu-checklist__item" :class="itemClass(item)">
                    <lu-checklist-row :can-reroute="canReroute" :item="item" :mode="mode" :checked="isChecked(item)" :disabled="disabled"
                        @toggle="toggle(item, $event)" @deviate="$emit('deviate', [item.key])" @reroute="$emit('reroute', $event)" />
                </li>
            </ul>
        </div>
        <ul v-else class="lu-checklist__list">
            <li class="lu-checklist__item" :class="itemClass(group.items[0])">
                <lu-checklist-row :can-reroute="canReroute" :item="group.items[0]" :mode="mode" :checked="isChecked(group.items[0])" :disabled="disabled"
                    @toggle="toggle(group.items[0], $event)" @deviate="$emit('deviate', [group.items[0].key])" @reroute="$emit('reroute', $event)" />
            </li>
        </ul>
    </template>

    <p v-if="mode === 'check' && checklist.required && missing" class="lu-checklist__missing">
        <mt-icon name="regular-info-circle" size="12px" />
        {{ $tc('ld-opus.checklist.missing', missing, { n: missing }) }}
    </p>
</div>`,

    emits: ['update:modelValue', 'deviate', 'reroute'],

    props: {
        checklist: { type: Object, required: true },
        /** „check“ (abhaken), „result“ (Ergebnis in der Akte) oder „overview“ (nur Sollwerte, ohne Haken) */
        mode: { type: String, default: 'check' },
        /** abgehakte Schlüssel (nur mode check) */
        modelValue: { type: Array, default: () => [] },
        /** Schritt-ID für den Zwischenstand im Gerät (sessionStorage); leer = nicht merken */
        stepId: { type: String, default: null },
        disabled: { type: Boolean, default: false },
        /** Akte: Umleiten am Schritt erlaubt – sonst kein Knopf beim Umleit-Vorschlag */
        canReroute: { type: Boolean, default: true },
    },

    data() {
        return { collapseAt: MOTIF_COLLAPSE };
    },

    computed: {
        /** Aufeinanderfolgende Motiv-Zeilen desselben Prüfpunkts bilden eine Gruppe, alles andere steht einzeln. */
        groups() {
            const groups = [];
            this.checklist.items.forEach((item) => {
                const last = groups[groups.length - 1];
                if (item.motif && last?.motifs && last.itemKey === item.itemKey) {
                    last.items.push(item);
                } else if (item.motif) {
                    groups.push({ key: `m:${item.itemKey}`, itemKey: item.itemKey, motifs: true, label: this.groupLabel(item), items: [item] });
                } else {
                    groups.push({ key: item.key, motifs: false, items: [item] });
                }
            });
            return groups;
        },
        missing() {
            return this.checklist.items.filter((i) => !this.modelValue.includes(i.key)).length;
        },
    },

    created() {
        if (this.mode === 'check' && this.stepId && !this.modelValue.length) {
            const saved = this.readDraft();
            if (saved.length) {
                this.$emit('update:modelValue', saved);
            }
        }
    },

    methods: {
        formatDateTime,

        /** „Stückzahl Motiv 2 von 3“ → „Stückzahl“ als Kopf der Gruppe (ohne Motivteil). */
        groupLabel() {
            return this.$tc('ld-opus.checklist.quantity');
        },

        isChecked(item) {
            return this.modelValue.includes(item.key);
        },

        itemClass(item) {
            if (this.mode === 'check') {
                return { 'is--checked': this.isChecked(item) };
            }
            return { 'is--ok': item.ok === true, 'is--failed': item.ok === false };
        },

        groupCount(group) {
            return group.items.filter((i) => this.isChecked(i)).length;
        },

        groupDone(group) {
            return this.groupCount(group) === group.items.length;
        },

        toggle(item, checked) {
            const set = new Set(this.modelValue);
            if (checked) {
                set.add(item.key);
            } else {
                set.delete(item.key);
            }
            this.update([...set]);
        },

        toggleGroup(group) {
            const set = new Set(this.modelValue);
            const done = this.groupDone(group);
            group.items.forEach((i) => (done ? set.delete(i.key) : set.add(i.key)));
            this.update([...set]);
        },

        update(keys) {
            this.$emit('update:modelValue', keys);
            this.writeDraft(keys);
        },

        readDraft() {
            try {
                const keys = JSON.parse(window.sessionStorage.getItem(DRAFT_PREFIX + this.stepId) || '[]');
                const known = new Set(this.checklist.items.map((i) => i.key));
                return Array.isArray(keys) ? keys.filter((k) => known.has(k)) : [];
            } catch {
                return [];
            }
        },

        writeDraft(keys) {
            if (!this.stepId) {
                return;
            }
            try {
                window.sessionStorage.setItem(DRAFT_PREFIX + this.stepId, JSON.stringify(keys));
            } catch {
                // ohne Speicher bleiben die Haken nur bis zum Neuladen
            }
        },
    },
};
