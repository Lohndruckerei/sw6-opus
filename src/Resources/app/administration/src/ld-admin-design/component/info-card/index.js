/* GENERIERT aus ld-admin-design 4.3.0 (3d8c254) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
import { helpMixin } from '../../help';

/**
 * Erklärkarte (DESIGN.md 7.9): Info-Banner oben in einem Bereich, schließbar. Seit 3.0: beim ersten Besuch offen,
 * danach eingeklappt als „? Erklärung“; „open“ im localStorage (`ld-opus.info.<name>`) hält sie offen, bis man sie schließt.
 *
 *   <ldd-info-card name="workspace-eingang" :title="…">Ein Satz, was hier passiert, mit Beispiel.</ldd-info-card>
 */
export default {
    template: `
<div class="ldd-info-card">
    <mt-banner
        v-if="shown"
        variant="info"
        icon="regular-lightbulb"
        :title="title"
        :closable="!lddHelpMode"
        @close="setOpen(false)"
    >
        <slot />
    </mt-banner>
    <button v-else type="button" class="ldd-info-card__reopen" @click="setOpen(true)">
        <mt-icon name="regular-question-circle" size="14px" />
        {{ $tc('ldd-design.infoCard.show') }}
    </button>
</div>`,

    props: {
        name: { type: String, required: true },
        title: { type: String, required: true },
    },

    mixins: [helpMixin],

    data() {
        return { open: true };
    },

    computed: {
        /** Im Hilfemodus immer offen; das gemerkte Einklappen bleibt erhalten. */
        shown() {
            return this.open || this.lddHelpMode;
        },

        storageKey() {
            return `ld-opus.info.${this.name}`;
        },
    },

    created() {
        try {
            // Erster Besuch: offen und sofort als gesehen merken, danach eingeklappt („? Erklärung“); „Erklärung anzeigen“ öffnet sie wieder.
            const stored = window.localStorage.getItem(this.storageKey);
            this.open = stored === null || stored === 'open';
            if (stored === null) {
                window.localStorage.setItem(this.storageKey, 'closed');
            }
        } catch {
            this.open = true;
        }
    },

    methods: {
        setOpen(open) {
            this.open = open;
            try {
                window.localStorage.setItem(this.storageKey, open ? 'open' : 'closed');
            } catch {
                // ohne Speicher bleibt die Wahl bis zum Neuladen
            }
        },
    },
};
