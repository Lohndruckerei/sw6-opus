/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
import { daysUntil, urgencyLevel } from '../../urgency';

/**
 * Dringlichkeits-Chip (ab 4.7, DESIGN.md 7.35): gebuchte Produktionszeit je Position, Farbe nach Restzeit.
 *
 *   <ldd-urgency-chip :days="0.5" :due="item.dueDate" />      → „Express 0,5 AT“ (rot)
 *
 * days: gebuchte Produktionszeit in AT (aus Mensura); due: Versandtermin bzw. Datenschluss (YYYY-MM-DD oder ISO-Zeitpunkt).
 * Rot = heute fällig, überfällig oder höchstens 0,5 AT; Gelb = morgen oder höchstens 1 AT; sonst neutral. Pulsieren nur bei Rot,
 * dezent, aus bei „Bewegung reduzieren“. Immer mit Text (nie nur Farbe); der Tooltip nennt den Termin.
 * Ohne `days` und ohne `due` erscheint nichts. `quiet` blendet die neutrale Stufe aus (nur dringende Positionen zeigen den Chip).
 */
export default {
    template: `
<span
    v-if="show"
    class="ldd-urgency-chip"
    :class="['is--' + level, { 'is--pulse': level === 'red' }]"
    :title="help"
>
    <mt-icon class="ldd-urgency-chip__icon" name="regular-hourglass" size="12px" />
    <span class="ldd-urgency-chip__label">{{ label }}</span>
</span>`,

    props: {
        days: { type: [Number, String], required: false, default: null },
        due: { type: [String, Date], required: false, default: null },
        quiet: { type: Boolean, required: false, default: false },
    },

    computed: {
        level() {
            return urgencyLevel({ days: this.days, due: this.due });
        },

        booked() {
            return this.days === null || this.days === '' ? null : Number(this.days);
        },

        show() {
            if (this.booked === null && this.due === null) {
                return false;
            }

            return !(this.quiet && this.level === 'none');
        },

        label() {
            if (this.booked === null || Number.isNaN(this.booked)) {
                return this.dueText;
            }
            const amount = new Intl.NumberFormat(undefined, { maximumFractionDigits: 1 }).format(this.booked);
            const text = this.$t('ldd-design.urgency.days', { days: amount });

            return this.booked <= 0.5 ? this.$t('ldd-design.urgency.express', { text }) : text;
        },

        left() {
            return daysUntil(this.due);
        },

        dueText() {
            if (this.left === null) {
                return '';
            }
            if (this.left < 0) {
                return this.$t('ldd-design.urgency.overdue', { days: -this.left });
            }
            if (this.left === 0) {
                return this.$t('ldd-design.urgency.today');
            }

            return this.left === 1 ? this.$t('ldd-design.urgency.tomorrow') : this.$t('ldd-design.urgency.inDays', { days: this.left });
        },

        help() {
            const parts = [this.$t(`ldd-design.urgency.level.${this.level}`)];
            if (this.dueText && this.dueText !== this.label) {
                parts.push(this.dueText);
            }

            return parts.join(' · ');
        },
    },
};
