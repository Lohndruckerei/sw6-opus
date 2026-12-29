/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/**
 * Arbeitskarte (ab 4.12, DESIGN.md 7.41, Koordination Bedienung 5): **eine** Karte je Eintrag, an jeder Station gleich aufgebaut.
 *
 *   <ldd-work-card number="2610019" customer="Muster GmbH" :due="item.dueDate" :days="item.days" :status="{ state: 'info', label: 'In Produktion' }"
 *       :flags="[{ key: 'rework', label: 'Nachbestellung' }]" selectable v-model:selected="picked" dense
 *       :next-step="{ next: { label: 'Verpackung' } }" :actions="[{ key: 'back' }, { key: 'problem' }]"
 *       openable @open="open(item)" @next="({ target, reason }) => forward(item, target, reason)" @action="onAction">
 *       <template #chips><ldd-chip label="Intern" /></template>
 *       <template #content>Plakat A1 · 20 Stück · Papier 150 g</template>
 *       <template #extra>…Stationsspezifisches: Paketschein, Sammelform, Maschine, Prüfliste…</template>
 *   </ldd-work-card>
 *
 * Aufbau von oben nach unten: Kopfzeile (Häkchen · Nummer · Kunde · `flags` · Termin-Chip · Status · `chips`) → Inhalt (`quantity` und Slot `content`)
 * → Slot `extra` (**fester Platz für Stationsspezifisches**) → Fuß: rechts unten „⋯“ (Nebenaktionen) und der Hauptknopf `ldd-next-step`, nie ein zweiter
 * gleichrangiger Knopf. `dense`: höchstens zwei Zeilen (Fuß rechts in der Kopfzeile), damit 25 statt 6–8 Karten auf den Schirm passen.
 * - `positions` (gruppierte Karte, z. B. mehrere Positionen einer Bestellung): `[{ id, label, quantity, due, days, status, flags, nextStep, disabled }]`.
 *   Jede Zeile hat eigenes Häkchen (`v-model:selected-ids`), Termin, Status und eigenen Weiter-Knopf; die Auswahl geht **je Position**.
 * - `actions`: `[{ key, label?, disabled?, tooltip? }]` im Menü „⋯“; Beschriftung für `back`, `problem`, `reroute`, `move`, `skip`, `hold`, `resume`, `followup` aus der Vorlage.
 * - `to` bzw. `openable` + `@open`: die ganze Karte ist klickbar (Knöpfe, Häkchen, Links ausgenommen); Enter öffnet.
 * - **Verschieben (4.20, 7.51):** `move` zeigt rechts neben „Weiter an …“ den Knopf `ldd-move`, `moveIn` das Kennzeichen „von …: Grund“
 *   (je Position: `positions[].move` / `positions[].moveIn`). Ereignis `moved` (auch nach „Zurückgeben“).
 * Ereignisse: `open`, `update:selected`, `update:selectedIds`, `next` (`{ position?, target, reason, checks }`), `substep` (`{ position?, key }`), `action` (`{ key, position? }`).
 * Die Karte ruft nichts auf; das Plugin führt aus (wie `ldd-station-actions`).
 */
export default {
    template: `
<article
    class="ldd-work-card"
    :class="[lddDesignClass, { 'is--dense': dense, 'is--selected': selected, 'is--clickable': clickable, 'is--grouped': hasPositions }]"
    :tabindex="clickable ? 0 : null"
    @click="onCardClick"
    @keydown.enter.self="open"
>
    <header class="ldd-work-card__head">
        <label v-if="selectable && !hasPositions" class="ldd-work-card__check" @click.stop>
            <input type="checkbox" :checked="selected" :aria-label="$tc('ldd-design.workCard.select', 0, { number })" @change="$emit('update:selected', $event.target.checked)" />
        </label>
        <h3 class="ldd-work-card__title">
            <span class="ldd-work-card__number">{{ number }}</span>
            <span v-if="customer" class="ldd-work-card__customer">{{ customer }}</span>
        </h3>
        <template v-for="flag in flags" :key="flag.key">
            <button v-if="flag.title" type="button" class="ldd-work-card__flag" :aria-expanded="openFlag === flag.key ? 'true' : 'false'" :aria-label="flag.label + ': ' + flag.title" @click.stop="toggleFlag(flag.key)" @keydown.esc.stop="openFlag = null" @blur="openFlag = null">
                <ldd-chip :label="flag.label" :color="flag.color || 'c1'" :icon="flag.icon || null" :title="flag.title" />
                <span v-if="openFlag === flag.key" class="ldd-work-card__tip" role="tooltip">{{ flag.title }}</span>
            </button>
            <span v-else class="ldd-work-card__flag"><ldd-chip :label="flag.label" :color="flag.color || 'c1'" :icon="flag.icon || null" /></span>
        </template>
        <span class="ldd-work-card__meta">
            <ldd-urgency-chip v-if="due || days" :due="due" :days="days" />
            <ldd-status v-if="status" :state="status.state" :label="status.label" />
            <slot name="chips" />
        </span>
        <div v-if="dense && !hasPositions" class="ldd-work-card__foot is--inline" @click.stop>
            <slot name="footer"><span /></slot>
            <ldd-work-card-actions :actions="actions" :next-step="nextStep" :move="move" :move-button="moveButton" :return-button="returnButton" :move-in="moveIn" :busy="busy" @action="onAction" @next="onNext(null, $event)" @substep="onSubstep(null, $event)" @moved="$emit('moved', $event)" />
        </div>
    </header>

    <ldd-move-note v-if="moveIn && !hasPositions" :move-in="moveIn" @changed="$emit('moved', $event)" />

    <div v-if="quantity || $slots.content" class="ldd-work-card__content">
        <span v-if="quantity" class="ldd-work-card__quantity">{{ quantity }}</span>
        <slot name="content" />
    </div>

    <ul v-if="hasPositions" class="ldd-work-card__positions">
        <li v-for="position in positions" :key="position.id" class="ldd-work-card__position" :class="{ 'is--selected': isPicked(position.id) }" @click.stop>
            <label v-if="selectable" class="ldd-work-card__check">
                <input type="checkbox" :checked="isPicked(position.id)" :disabled="!!position.disabled" :aria-label="$tc('ldd-design.workCard.select', 0, { number: position.label })" @change="togglePosition(position.id, $event.target.checked)" />
            </label>
            <span class="ldd-work-card__position-label">{{ position.label }}</span>
            <span v-if="position.quantity" class="ldd-work-card__quantity">{{ position.quantity }}</span>
            <template v-for="flag in position.flags || []" :key="flag.key">
                <button v-if="flag.title" type="button" class="ldd-work-card__flag" :aria-expanded="openFlag === position.id + flag.key ? 'true' : 'false'" :aria-label="flag.label + ': ' + flag.title" @click.stop="toggleFlag(position.id + flag.key)" @keydown.esc.stop="openFlag = null" @blur="openFlag = null">
                    <ldd-chip :label="flag.label" :color="flag.color || 'c1'" :icon="flag.icon || null" :title="flag.title" />
                    <span v-if="openFlag === position.id + flag.key" class="ldd-work-card__tip" role="tooltip">{{ flag.title }}</span>
                </button>
                <span v-else class="ldd-work-card__flag"><ldd-chip :label="flag.label" :color="flag.color || 'c1'" :icon="flag.icon || null" /></span>
            </template>
            <ldd-move-note v-if="position.moveIn" :move-in="position.moveIn" @changed="$emit('moved', $event)" />
            <ldd-urgency-chip v-if="position.due || position.days" :due="position.due" :days="position.days" />
            <ldd-status v-if="position.status" :state="position.status.state" :label="position.status.label" />
            <ldd-work-card-actions
                v-if="position.nextStep || position.move || position.moveButton || position.returnButton || position.moveIn"
                class="ldd-work-card__position-action"
                :next-step="position.nextStep || null"
                :move="position.move || null"
                :move-button="position.moveButton || null"
                :return-button="position.returnButton || null"
                :move-in="position.moveIn || null"
                :busy="busy"
                @moved="$emit('moved', $event)"
                @next="onNext(position, $event)"
                @substep="onSubstep(position, $event)"
            />
        </li>
    </ul>

    <div v-if="$slots.extra" class="ldd-work-card__extra" @click.stop><slot name="extra" /></div>

    <footer v-if="!dense || hasPositions" class="ldd-work-card__foot" @click.stop>
        <slot name="footer"><span /></slot>
        <ldd-work-card-actions :actions="actions" :next-step="hasPositions ? null : nextStep" :move="hasPositions ? null : move" :move-button="hasPositions ? null : moveButton" :return-button="hasPositions ? null : returnButton" :move-in="hasPositions ? null : moveIn" :busy="busy" @action="onAction" @next="onNext(null, $event)" @substep="onSubstep(null, $event)" @moved="$emit('moved', $event)" />
    </footer>
</article>`,

    mixins: [Shopware.Mixin.getByName('ldd-design')],

    emits: ['open', 'update:selected', 'update:selectedIds', 'next', 'substep', 'action', 'moved'],

    props: {
        number: { type: String, required: true },
        customer: { type: String, default: '' },
        quantity: { type: [String, Number], default: '' },
        due: { type: [String, Date], default: null },
        days: { type: [Number, String], default: null },
        /** { state, label } wie `ldd-status` */
        status: { type: Object, default: null },
        /** kleine Kennzeichen am Titel [{ key, label, color?, icon?, title? }] (Nachbestellung, Teillieferung, Reklamation); `title` (ab 4.22)
         * erscheint beim Überfahren und beim Antippen */
        flags: { type: Array, default: () => [] },
        selectable: { type: Boolean, default: false },
        selected: { type: Boolean, default: false },
        selectedIds: { type: Array, default: () => [] },
        dense: { type: Boolean, default: false },
        positions: { type: Array, default: () => [] },
        /** Props von `ldd-next-step` ({ next, targets, checks, substeps, … }) */
        nextStep: { type: Object, default: null },
        actions: { type: Array, default: () => [] },
        /** 4.20: Props für `ldd-move` ({ positionIds, labels, workspaceId }); Knopf rechts neben „Weiter an …“ */
        move: { type: Object, default: null },
        /** 4.25: Ordos `moveButton` / `returnButton` für den Werkzeugkasten (je Position: `positions[].moveButton` …) */
        moveButton: { type: Object, default: null },
        returnButton: { type: Object, default: null },
        /** 4.20: `moveIn` aus Ordo, Kennzeichen „von …: Grund“ */
        moveIn: { type: Object, default: null },
        busy: { type: Boolean, default: false },
        to: { type: [String, Object], default: null },
        /** ganze Karte klickbar (Ereignis `open`); mit `to` automatisch */
        openable: { type: Boolean, default: false },
    },

    data() {
        return { openFlag: null };
    },

    computed: {
        hasPositions() {
            return this.positions.length > 0;
        },

        clickable() {
            return !!this.to || this.openable;
        },
    },

    methods: {
        toggleFlag(key) {
            this.openFlag = this.openFlag === key ? null : key;
        },

        isPicked(id) {
            return this.selectedIds.includes(id);
        },

        togglePosition(id, on) {
            const rest = this.selectedIds.filter((item) => item !== id);
            this.$emit('update:selectedIds', on ? [...rest, id] : rest);
        },

        open() {
            if (this.to) {
                this.$router.push(this.to);
            }
            this.$emit('open');
        },

        onCardClick(event) {
            if (!this.clickable || event.target.closest('button, a, input, label, [role="menu"]')) {
                return;
            }
            this.open();
        },

        onNext(position, payload) {
            this.$emit('next', { position, ...payload });
        },

        onSubstep(position, key) {
            this.$emit('substep', { position, key });
        },

        onAction(key) {
            this.$emit('action', { key });
        },
    },
};
