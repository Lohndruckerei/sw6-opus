/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/**
 * Früher Schalter „Design A | B | C“; seit der Entscheidung für B nur noch der Knopf „Markieren“:
 * Plugin-Markierung (Testmodus) für alle Lohndruckerei-Plugins, siehe marker.js (auch Alt+Umschalt+M).
 * Platz: Smart-Bar (#smart-bar-actions), vor „Speichern“. Name bleibt, damit vorhandene Seiten ihn behalten.
 */
export default {
    template: `
<div v-if="isAdmin" class="ldd-design-switch" role="group" :aria-label="$tc('ldd-design.marker.title')">
    <button
        v-tooltip.bottom="{ message: $tc('ldd-design.marker.toggleTitle'), appearance: 'light' }"
        type="button"
        class="ldd-design-switch__option ldd-design-switch__marker"
        :class="{ 'is--active': markerActive }"
        :aria-pressed="markerActive ? 'true' : 'false'"
        @click="toggleMarker"
    >
        {{ $tc('ldd-design.marker.toggle') }}
    </button>
</div>`,

    data() {
        return {
            markerActive: window.ldAdminMarker?.active ?? false,
            markerOff: null,
        };
    },

    computed: {
        /** Nur Administratoren sehen den Schalter „Markieren“ (Arbeitsplatz-Benutzer nicht). */
        isAdmin() {
            const user = Shopware.Store.get('session').currentUser;

            return !!user && Shopware.Service('acl')?.isAdmin() === true;
        },
    },

    created() {
        this.markerOff = window.ldAdminMarker?.onChange((active) => {
            this.markerActive = active;
        }) ?? null;
    },

    unmounted() {
        this.markerOff?.();
    },

    methods: {
        toggleMarker() {
            window.ldAdminMarker?.toggle();
        },
    },
};
