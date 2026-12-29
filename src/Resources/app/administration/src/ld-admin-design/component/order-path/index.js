/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/**
 * Auftragsweg (DESIGN.md 7.20, ab 4.0): Leiste der Stationen einer Position, z. B. Annahme ✓ → Prüfen ✓ → RIP ● → Mimaki D → Verpacken → Versand.
 * Reine Anzeige; den Weg stellt das Plugin zusammen (Ordo), die Leiste zeichnet ihn.
 *
 *   <ldd-order-path :steps="[{ key: 'rip', label: 'RIP', state: 'current', hint: 'seit 09:12' }]" @select="open" />
 *
 * `state`: done (erledigt), current (aktuell), blocked (angehalten/Problem), planned (geplant, Vorgabe), skipped (übersprungen).
 * Klickbar, wenn `to` am Schritt steht oder `@select` benutzt wird.
 */
const ICONS = { done: 'regular-checkmark-xs', current: 'regular-circle', blocked: 'regular-exclamation-triangle', skipped: 'regular-minus-xs' };

export default {
    template: `
<ol class="ldd-order-path" :aria-label="$tc('ldd-design.orderPath.label')">
    <li
        v-for="step in steps"
        :key="step.key"
        class="ldd-order-path__step"
        :class="'is--' + (step.state || 'planned')"
        :aria-current="step.state === 'current' ? 'step' : null"
    >
        <a v-if="step.to" href="#" class="ldd-order-path__link" :title="step.hint || ''" @click.prevent="open(step)">
            <mt-icon v-if="icon(step)" :name="icon(step)" size="12px" />
            <span>{{ step.label }}</span>
        </a>
        <span v-else class="ldd-order-path__link" :title="step.hint || ''" @click="$emit('select', step)">
            <mt-icon v-if="icon(step)" :name="icon(step)" size="12px" />
            <span>{{ step.label }}</span>
        </span>
    </li>
</ol>`,

    emits: ['select'],

    props: {
        steps: { type: Array, required: true },
    },

    methods: {
        icon(step) {
            return ICONS[step.state || 'planned'] || null;
        },

        open(step) {
            this.$emit('select', step);
            this.$router.push(step.to);
        },
    },
};
