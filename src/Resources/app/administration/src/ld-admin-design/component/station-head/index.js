/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/**
 * Stationskopf (ab 4.9, DESIGN.md 7.37, Testtag A3 / L3): ein Seitenkopf für alle Stationsseiten, damit sie überall gleich aufgebaut sind.
 *
 *   <ldd-station-head name="ordo-service" :title="$tc('…title')" :count="total" :info="$tc('…help')" :active-filters="n" :tools="tools"
 *                     @tool="onTool" @reset-filters="reset">
 *       <template #search>…</template>
 *       <template #filters>…</template>
 *   </ldd-station-head>
 *
 * Ab 4.12 für die Akte (7.41): Slot `meta` (Kunde, Datum, Betrag …), `notice` (Warnung unter dem Titel, z. B. „Rechnungskauf gesperrt“, mit Link) und
 * `chips` (rechts: Arbeitsplatz-Sprung, Zahlstatus). Im Kopf der Akte gelten frühester Termin und Sammelstatus; Status je Position stehen in den Positionszeilen.
 *
 * Aufbau von oben nach unten: **Titel mit Zahl** (`count`, `count-info` für eine graue Info-Zahl), optional eine Zeile `subtitle`,
 * darunter die **Stationsleiste** (`ldd-station-bar`: Filter und Suche links, Werkzeuge rechts), zuunterst die **Erklärkarte**
 * (`info`, eingeklappt, im Hilfemodus offen). Innerhalb von `ldd-workspace-frame` (Slot `station-bar`) steht der Titel schon im
 * Rahmenkopf; dort nur `ldd-station-bar` nutzen. Dieser Baustein ist für Seiten, die den Rahmenkopf nicht liefert (alte Ordo-Seiten).
 */
export default {
    template: `
<header class="ldd-station-head" :class="lddDesignClass">
    <div class="ldd-station-head__title-row">
        <h1 class="ldd-station-head__title">{{ title }}</h1>
        <span
            v-if="count !== null && count !== undefined"
            class="ldd-station-head__count"
            :class="{ 'is--info': countInfo }"
        >{{ count }}</span>
        <slot name="title-extra" />
        <span v-if="$slots.chips" class="ldd-station-head__chips"><slot name="chips" /></span>
    </div>
    <p v-if="subtitle" class="ldd-station-head__sub">{{ subtitle }}</p>
    <p v-if="$slots.meta" class="ldd-station-head__meta"><slot name="meta" /></p>
    <div v-if="$slots.notice" class="ldd-station-head__notice" role="status"><slot name="notice" /></div>

    <ldd-station-bar
        v-if="$slots.filters || $slots.search || tools.length"
        :name="name"
        :active-filters="activeFilters"
        :filter-summary="filterSummary"
        :tools="tools"
        @tool="(key) => $emit('tool', key)"
        @reset-filters="$emit('reset-filters')"
    >
        <template v-if="$slots.search" #search><slot name="search" /></template>
        <template v-if="$slots.filters" #filters><slot name="filters" /></template>
        <template v-if="$slots.tools" #tools><slot name="tools" /></template>
    </ldd-station-bar>

    <ldd-info-card v-if="info" :name="'station-head-' + name" :title="title" start-closed>
        {{ info }}
    </ldd-info-card>
</header>`,

    mixins: [Shopware.Mixin.getByName('ldd-design')],

    emits: ['tool', 'reset-filters'],

    props: {
        name: { type: String, required: true },
        title: { type: String, required: true },
        count: { type: [Number, String], required: false, default: null },
        countInfo: { type: Boolean, required: false, default: false },
        subtitle: { type: String, required: false, default: '' },
        info: { type: String, required: false, default: '' },
        activeFilters: { type: Number, required: false, default: 0 },
        filterSummary: { type: String, required: false, default: '' },
        tools: { type: Array, required: false, default: () => [] },
    },
};
