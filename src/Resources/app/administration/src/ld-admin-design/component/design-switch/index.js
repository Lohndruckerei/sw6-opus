/* GENERIERT aus ld-admin-design 1.7.0 (62281af) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/**
 * Früher Schalter „Design A | B | C“; seit der Entscheidung für B nur noch der Knopf „Markieren“:
 * Plugin-Markierung (Testmodus) für alle Lohndruckerei-Plugins, siehe marker.js (auch Alt+Umschalt+M).
 * Platz: Smart-Bar (#smart-bar-actions), vor „Speichern“. Name bleibt, damit vorhandene Seiten ihn behalten.
 */
export default {
    template: `
<div class="lu-design-switch" role="group" :aria-label="$tc('lu-design.marker.title')">
    <button
        v-tooltip.bottom="{ message: $tc('lu-design.marker.toggleTitle'), appearance: 'light' }"
        type="button"
        class="lu-design-switch__option lu-design-switch__marker"
        :class="{ 'is--active': markerActive }"
        :aria-pressed="markerActive ? 'true' : 'false'"
        @click="toggleMarker"
    >
        {{ $tc('lu-design.marker.toggle') }}
    </button>
</div>`,

    data() {
        return {
            markerActive: window.ldAdminMarker?.active ?? false,
            markerOff: null,
        };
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
