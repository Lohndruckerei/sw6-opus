/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/**
 * Weg in Schritten (4.20, DESIGN.md 7.52, Muster „Produktionsweg“): je Schritt **eine** Zeile mit Maschine, den wichtigsten
 * Werten und der Anweisung, eingeklappt; „Bearbeiten“ klappt auf. Ohne `editable` sieht alles gleich aus, nur ohne Bedienung.
 * Die Daten und die Felder zum Bearbeiten liefert das Plugin; hier ist nichts auf Stationen oder Prozesse festgelegt.
 *
 *   <ldd-route :steps="steps" :editable="access.level !== 'view'" :instruction="job.instruction" :warnings="warnings"
 *       next-label="Laminieren" :dirty="changed" :busy="saving" :error="error"
 *       @confirm="confirmAndForward" @save="save" @discard="reload" @move="reorder" @drop="drop">
 *       <template #edit="{ step }">
 *           <ldd-choice-list v-model="step.stationId" label="Maschine" :options="machines(step)" />
 *           … Felder, Anweisung …
 *       </template>
 *       <template #add><mt-button size="small" variant="secondary">Schritt hinzufügen</mt-button></template>
 *   </ldd-route>
 *
 * Schritt: `{ key, title, state: 'done'|'current'|'planned'|'dropped', station: { name, icon?, color? }, values: [{ label, value,
 * manual?, deviation? }], instruction?, manual?, deviation? (Text „bestellt → geändert“ oder true), lockedReason?, canEdit?,
 * canMoveUp?, canMoveDown?, canDrop? }`. Ereignisse `move` `{ key, delta }`, `drop` `{ key, drop }`.
 * **Bestätigen:** Passt alles, genügt der Knopf „Weg bestätigen und weiter an …“ (`next-label`; leer = „Weg bestätigen“).
 */
export default {
    template: `
<section class="ldd-route" :class="lddDesignClass" :aria-busy="busy ? 'true' : 'false'">
    <p v-if="instruction" class="ldd-route__instruction">
        <mt-icon name="regular-exclamation-circle" size="16px" />
        <span><strong>{{ $tc('ldd-design.route.instructionAll') }}</strong> {{ instruction }}</span>
    </p>
    <p v-if="accessReason" class="ldd-route__access">{{ accessReason }}</p>

    <p v-if="!steps.length" class="ldd-route__empty">{{ emptyText || $tc('ldd-design.route.empty') }}</p>

    <ol v-else class="ldd-route__steps">
        <li v-for="(step, index) in steps" :key="step.key" class="ldd-route__step" :class="['is--' + (step.state || 'planned'), { 'is--open': isOpen(step) }]">
            <span class="ldd-route__marker" aria-hidden="true">
                <mt-icon v-if="step.state === 'done'" name="regular-checkmark" size="12px" />
                <template v-else>{{ index + 1 }}</template>
            </span>
            <div class="ldd-route__content">
                <div class="ldd-route__row">
                    <div class="ldd-route__main">
                        <span class="ldd-route__title">{{ step.title }}</span>
                        <span v-if="step.station?.name && step.station.name !== step.title" class="ldd-route__station">{{ step.station.name }}</span>
                        <span v-else-if="!step.station?.name" class="ldd-route__station is--missing">{{ $tc('ldd-design.route.noMachine') }}</span>
                        <span v-if="step.state === 'current'" class="ldd-route__chip is--current">{{ $tc('ldd-design.route.current') }}</span>
                        <span v-else-if="step.state === 'dropped'" class="ldd-route__chip">{{ $tc('ldd-design.route.dropped') }}</span>
                        <span v-if="step.manual" class="ldd-route__chip is--manual">{{ $tc('ldd-design.route.manual') }}</span>
                        <span v-if="step.deviation" class="ldd-route__chip is--deviation">
                            <mt-icon name="regular-exclamation-triangle" size="12px" />
                            {{ $tc('ldd-design.route.deviation') }}
                        </span>
                    </div>
                    <dl v-if="step.values?.length" class="ldd-route__values">
                        <div v-for="value in step.values" :key="value.label" :class="{ 'is--deviation': value.deviation, 'is--manual': value.manual }">
                            <dt>{{ value.label }}</dt>
                            <dd>{{ value.value || '–' }}</dd>
                        </div>
                    </dl>
                    <p v-if="typeof step.deviation === 'string'" class="ldd-route__deviation">{{ step.deviation }}</p>
                    <p v-if="step.instruction" class="ldd-route__note">
                        <mt-icon name="regular-exclamation-circle" size="14px" /> {{ step.instruction }}
                    </p>
                </div>

                <div v-if="isOpen(step)" :id="panelId(step)" class="ldd-route__panel">
                    <p v-if="step.lockedReason" class="ldd-route__locked">{{ step.lockedReason }}</p>
                    <slot name="edit" :step="step" />
                    <div v-if="step.canMoveUp || step.canMoveDown || step.canDrop" class="ldd-route__order">
                        <mt-button v-if="step.canMoveUp" size="small" variant="secondary" @click="$emit('move', { key: step.key, delta: -1 })">
                            <mt-icon name="regular-chevron-up-xs" size="12px" /> {{ $tc('ldd-design.route.up') }}
                        </mt-button>
                        <mt-button v-if="step.canMoveDown" size="small" variant="secondary" @click="$emit('move', { key: step.key, delta: 1 })">
                            <mt-icon name="regular-chevron-down-xs" size="12px" /> {{ $tc('ldd-design.route.down') }}
                        </mt-button>
                        <mt-button v-if="step.canDrop" size="small" variant="secondary" @click="$emit('drop', { key: step.key, drop: step.state !== 'dropped' })">
                            {{ step.state === 'dropped' ? $tc('ldd-design.route.restore') : $tc('ldd-design.route.drop') }}
                        </mt-button>
                    </div>
                </div>
            </div>
            <button
                v-if="editable && step.canEdit"
                type="button"
                class="ldd-route__toggle"
                :aria-expanded="isOpen(step) ? 'true' : 'false'"
                :aria-controls="isOpen(step) ? panelId(step) : null"
                :aria-label="$tc(isOpen(step) ? 'ldd-design.route.closeStep' : 'ldd-design.route.editStep', 0, { step: step.title })"
                @click="toggle(step)"
            >
                <span class="ldd-route__toggle-text">{{ isOpen(step) ? $tc('ldd-design.route.close') : $tc('ldd-design.route.edit') }}</span>
                <mt-icon :name="isOpen(step) ? 'regular-chevron-up-xs' : 'regular-chevron-down-xs'" size="12px" />
            </button>
        </li>
    </ol>

    <template v-if="editable">
        <div v-if="$slots.add" class="ldd-route__add"><slot name="add" /></div>
        <ul v-if="warnings.length" class="ldd-route__warnings" role="alert">
            <li v-for="warning in warnings" :key="warning.key || warning.code || warning.text">
                <mt-icon name="regular-exclamation-triangle" size="14px" /> {{ warning.text || warning.message }}
            </li>
        </ul>
        <p v-if="error" class="ldd-route__error" role="alert">{{ error }}</p>
        <footer class="ldd-route__foot">
            <template v-if="dirty">
                <mt-button size="small" variant="secondary" :disabled="busy" @click="$emit('discard')">{{ $tc('ldd-design.route.discard') }}</mt-button>
                <mt-button size="small" variant="secondary" :disabled="busy" @click="$emit('save')">{{ $tc('ldd-design.route.save') }}</mt-button>
            </template>
            <slot name="footer" />
            <mt-button v-if="confirmable" size="small" variant="primary" class="ldd-route__confirm is--main" :disabled="busy" :is-loading="busy" @click="$emit('confirm')">
                <mt-icon name="regular-long-arrow-right" size="12px" />
                {{ nextLabel ? $tc('ldd-design.route.confirmNext', 0, { station: nextLabel }) : $tc('ldd-design.route.confirm') }}
            </mt-button>
        </footer>
    </template>
</section>`,

    mixins: [Shopware.Mixin.getByName('ldd-design')],

    emits: ['confirm', 'save', 'discard', 'move', 'drop', 'update:open'],

    props: {
        steps: { type: Array, default: () => [] },
        /** false = nur ansehen: gleiche Darstellung ohne Bedienelemente */
        editable: { type: Boolean, default: false },
        /** Satz, warum man nur ansehen kann (Opus `access.reason`) */
        accessReason: { type: String, default: '' },
        /** Anweisung für alle Stationen */
        instruction: { type: String, default: '' },
        /** [{ key?, code?, text | message }] */
        warnings: { type: Array, default: () => [] },
        /** Station nach dem Bestätigen („Weiter an …“) */
        nextLabel: { type: String, default: '' },
        confirmable: { type: Boolean, default: true },
        /** ungespeicherte Änderungen: „Verwerfen“ und „Speichern“ erscheinen */
        dirty: { type: Boolean, default: false },
        busy: { type: Boolean, default: false },
        error: { type: String, default: null },
        emptyText: { type: String, default: '' },
        /** offene Schritte (v-model:open); ohne Angabe merkt sich der Baustein selbst, welche offen sind */
        open: { type: Array, default: null },
    },

    data() {
        return { own: [], uid: Math.random().toString(36).slice(2, 8) };
    },

    computed: {
        openKeys() {
            return this.open || this.own;
        },
    },

    methods: {
        isOpen(step) {
            return this.editable && !!step.canEdit && this.openKeys.includes(step.key);
        },

        panelId(step) {
            return `ldd-route-${this.uid}-${step.key}`;
        },

        toggle(step) {
            const next = this.openKeys.includes(step.key)
                ? this.openKeys.filter((key) => key !== step.key)
                : [...this.openKeys, step.key];
            this.own = next;
            this.$emit('update:open', next);
        },
    },
};
