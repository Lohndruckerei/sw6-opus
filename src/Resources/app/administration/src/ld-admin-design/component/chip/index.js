/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
import { CHIP_COLORS } from '../../constants';

/**
 * Kategorie-Chip (DESIGN.md 7.3): getönt mit Farbbalken links.
 *
 * color: c1 | c2 | c3 | c4 (Kategorie-Farbe) oder neutral (Merkmal ohne Kategorie, z. B. „Ersatz für 4711“;
 *        grau, möglichst mit Icon und title als Erklärung)
 */
export default {
    template: `
<span
    class="ldd-chip"
    :style="{ '--ldd-t': 'var(--ldd-' + color + ')' }"
    :title="title"
>
    <mt-icon
        v-if="icon"
        class="ldd-chip__icon"
        :name="icon"
        size="12px"
    />
    <span class="ldd-chip__label">{{ label }}</span>
</span>`,

    props: {
        label: {
            type: String,
            required: true,
        },

        color: {
            type: String,
            required: false,
            default: 'c1',
            validator: (value) => CHIP_COLORS.includes(value),
        },

        icon: {
            type: String,
            required: false,
            default: null,
        },

        title: {
            type: String,
            required: false,
            default: null,
        },
    },
};
