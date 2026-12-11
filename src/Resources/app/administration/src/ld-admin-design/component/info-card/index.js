/* GENERIERT aus ld-admin-design 2.0.0 (0668499) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/**
 * Erklärkarte (DESIGN.md 7.9): Info-Banner oben in einem Bereich, schließbar. Die Wahl wird je Karte im
 * Browser gemerkt (localStorage `ld-opus.info.<name>`); geschlossen bleibt ein Link „Erklärung anzeigen“.
 *
 *   <ldd-info-card name="workspace-eingang" :title="…">Ein Satz, was hier passiert, mit Beispiel.</ldd-info-card>
 */
export default {
    template: `
<div class="ldd-info-card">
    <mt-banner
        v-if="open"
        variant="info"
        icon="regular-lightbulb"
        :title="title"
        closable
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

    data() {
        return { open: true };
    },

    computed: {
        storageKey() {
            return `ld-opus.info.${this.name}`;
        },
    },

    created() {
        try {
            this.open = window.localStorage.getItem(this.storageKey) !== 'closed';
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
