import './acl';
// „Nur ansehen“ (Admin-Design 2.3.0): luCanEdit für Komponenten im Arbeitsplatz-Rahmen
import './mixin/lu-edit';
import { registerStationType, registerWorkspace } from '../../ld-admin-design/workspace';
import { mainMenuEntry } from '../../ld-admin-design/mainmenu';
import { buildCounts, buildEntries, buildNotices, stationTypeCounts } from './workspace-nav';
import { openProblem, stepIdOf } from './problem-host';

// ldd-info-card kommt seit ld-admin-design 1.2.0 aus dem gemeinsamen Design (gleiche Props und Speicher-Schlüssel)
Shopware.Component.register('lu-job-card', () => import('./component/lu-job-card'));
Shopware.Component.register('lu-gang-card', () => import('./component/lu-gang-card'));
Shopware.Component.register('lu-gang-modal', () => import('./component/lu-gang-modal'));
Shopware.Component.register('lu-finish-modal', () => import('./component/lu-finish-modal'));
// Admin-API 0.3: Problem melden, Schritte von Hand
Shopware.Component.register('lu-problem-modal', () => import('./component/lu-problem-modal'));
// 0.18: Opus-Dialog „Problem melden“ für Ordos Seitenleiste, einmal an der Administration (auch in der Bestellansicht)
Shopware.Component.register('lu-problem-host', () => import('./component/lu-problem-host'));
Shopware.Component.override('sw-admin', {
    template: '{% block sw_admin %}{% parent %}<lu-problem-host v-if="isLoggedIn" />{% endblock %}',
});
Shopware.Component.register('lu-note-modal', () => import('./component/lu-note-modal'));
Shopware.Component.register('lu-add-step-modal', () => import('./component/lu-add-step-modal'));
Shopware.Component.register('lu-station-view', () => import('./component/lu-station-view'));
Shopware.Component.register('lu-job-file', () => import('./component/lu-job-file'));
Shopware.Component.register('lu-job-search', () => import('./component/lu-job-search'));
Shopware.Component.register('lu-workspace', () => import('./page/lu-workspace'));
// Einrichtung (Admin-API 0.2)
Shopware.Component.register('lu-setup', () => import('./component/lu-setup'));
Shopware.Component.register('lu-station-admin', () => import('./component/lu-station-admin'));
Shopware.Component.register('lu-station-modal', () => import('./component/lu-station-modal'));
Shopware.Component.register('lu-rule-list', () => import('./component/lu-rule-list'));
Shopware.Component.register('lu-rule-editor', () => import('./component/lu-rule-editor'));
Shopware.Component.register('lu-condition-node', () => import('./component/lu-condition-node'));
Shopware.Component.register('lu-action-row', () => import('./component/lu-action-row'));
Shopware.Component.register('lu-simulator', () => import('./component/lu-simulator'));
Shopware.Component.register('lu-change-log', () => import('./component/lu-change-log'));
Shopware.Component.register('lu-assignment-list', () => import('./component/lu-assignment-list'));
Shopware.Component.register('lu-assignment-modal', () => import('./component/lu-assignment-modal'));
// 0.7: Stations-Editor (Prozesse, Einstellungsarten, Maschine wählen)
Shopware.Component.register('lu-process-list', () => import('./component/lu-process-list'));
Shopware.Component.register('lu-process-modal', () => import('./component/lu-process-modal'));
Shopware.Component.register('lu-setting-type-list', () => import('./component/lu-setting-type-list'));
Shopware.Component.register('lu-setting-type-modal', () => import('./component/lu-setting-type-modal'));
Shopware.Component.register('lu-setting-value', () => import('./component/lu-setting-value'));
Shopware.Component.register('lu-machine-choice', () => import('./component/lu-machine-choice'));
Shopware.Component.register('lu-order-map', () => import('./component/lu-order-map'));
Shopware.Component.register('lu-checklist', () => import('./component/lu-checklist'));
Shopware.Component.register('lu-checklist-row', () => import('./component/lu-checklist-row'));
Shopware.Component.register('lu-checklist-editor', () => import('./component/lu-checklist-editor'));
Shopware.Component.register('lu-repeat-of', () => import('./component/lu-repeat-of'));
Shopware.Component.register('lu-assign-station-modal', () => import('./component/lu-assign-station-modal'));
Shopware.Component.register('lu-reroute-modal', () => import('./component/lu-reroute-modal'));
// 0.12 (N6a): Sammelversand – Versand-Ansicht je Bestellung
Shopware.Component.register('lu-shipping-view', () => import('./component/lu-shipping-view'));
Shopware.Component.register('lu-shipment-group', () => import('./component/lu-shipment-group'));
Shopware.Component.register('lu-shipment-move-modal', () => import('./component/lu-shipment-move-modal'));
Shopware.Component.register('lu-shipment-release-modal', () => import('./component/lu-shipment-release-modal'));
Shopware.Component.register('lu-shipment-finish-modal', () => import('./component/lu-shipment-finish-modal'));
// 0.14: Nummernschema und Reklamation – Chip der Job-Art, „Ersatz produzieren“, Einstellung „Job-Arten“
Shopware.Component.register('lu-job-kind-chip', () => import('./component/lu-job-kind-chip'));
Shopware.Component.register('lu-order-link', () => import('./component/lu-order-link'));
Shopware.Component.register('lu-bulk-modal', () => import('./component/lu-bulk-modal'));
Shopware.Component.register('lu-replacement-modal', () => import('./component/lu-replacement-modal'));
Shopware.Component.register('lu-job-kind-list', () => import('./component/lu-job-kind-list'));
Shopware.Component.register('lu-job-kind-modal', () => import('./component/lu-job-kind-modal'));
// Kennzahlen (Admin-API 0.4)
Shopware.Component.register('lu-metrics', () => import('./component/lu-metrics'));

const COLOR = '#0B6E79';

/**
 * Eigener Hauptmenüpunkt „Opus“ (interne Produktion). Wie Ordo type 'core', weil Shopware Plugin-Module nicht auf
 * die erste Menüebene lässt. Die Arbeitsoberfläche ist ein Vollbild ohne Shopware-Menü (coreRoute):
 *   /opus                         Stationsauswahl
 *   /opus/:stationId              Stationsansicht (wartet / in Arbeit / fertig)
 *   /opus/:stationId/job/:jobId   Job-Akte
 *   /opus/:stationId/versand/:orderId  Versand-Ansicht einer Bestellung (0.12, Sammelversand)
 *   /opus/einrichtung/:tab?       Einrichtung: Stationen, Prozesse, Einstellungen, Job-Arten, Regeln, Simulator
 *   /opus/einrichtung/regel/:ruleId  Regel bearbeiten („neu“ = anlegen)
 *   /opus/kennzahlen              Kennzahlen (Admin-API 0.4)
 */
Shopware.Module.register('ld-opus', {
    type: 'plugin',
    name: 'ld-opus',
    title: 'ld-opus.general.mainMenuItem',
    description: 'ld-opus.general.description',
    color: COLOR,
    icon: 'regular-printer',

    routes: {
        // Einrichtung und Kennzahlen ohne meta.privilege (DESIGN.md 7.46, F3): die Seite zeigt ohne Recht einen Hinweis
        // statt Shopwares Fehlerseite; die Admin-API prüft die Rechte weiter selbst.
        // feste Pfade vor /opus/:stationId (vue-router bevorzugt statische Abschnitte ohnehin)
        setup: {
            component: 'lu-workspace',
            path: '/opus/einrichtung/:tab(stationen|prozesse|einstellungen|jobarten|regeln|simulator|mitarbeiter)?',
            coreRoute: true,
            props: { default: (route) => ({ setupTab: route.params.tab || 'stationen' }) },
        },
        setupRule: {
            component: 'lu-workspace',
            path: '/opus/einrichtung/regel/:ruleId',
            coreRoute: true,
            props: { default: (route) => ({ setupTab: 'regeln', ruleId: route.params.ruleId }) },
        },
        metrics: {
            component: 'lu-workspace',
            path: '/opus/kennzahlen',
            coreRoute: true,
            props: { default: () => ({ metrics: true }) },
        },
        workspace: {
            component: 'lu-workspace',
            path: '/opus/:stationId?',
            coreRoute: true,
            props: { default: (route) => ({ stationId: route.params.stationId || null }) },
            meta: { privilege: 'ld_opus.viewer' },
        },
        job: {
            component: 'lu-workspace',
            path: '/opus/:stationId/job/:jobId',
            coreRoute: true,
            props: { default: (route) => ({ stationId: route.params.stationId, jobId: route.params.jobId }) },
            meta: { privilege: 'ld_opus.viewer' },
        },
        shipping: {
            component: 'lu-workspace',
            path: '/opus/:stationId/versand/:orderId',
            coreRoute: true,
            props: { default: (route) => ({ stationId: route.params.stationId, orderId: route.params.orderId }) },
            meta: { privilege: 'ld_opus.viewer' },
        },
    },

    // DESIGN.md 7.44 (Admin-Design 4.14): Eintrag „Opus“ unter dem gemeinsamen Hauptpunkt „Lohndruckerei“, öffnet die
    // Einrichtung; den Arbeitsplatz öffnet der gemeinsame Unterpunkt „Arbeitsplatz“ der Vorlage
    navigation: [mainMenuEntry({ path: 'ld.opus.setup', privilege: 'ld_opus.viewer', icon: 'regular-printer', color: COLOR })],
});

// Gemeinsamer Workspace-Guard und Umschalter (DESIGN.md 7.12): Mitarbeiter mit ausschließlich Arbeitsplatz-Rechten
// landen auf dem Arbeitsplatz; die Opus-Routen (Station, Akte, Versand, Einrichtung, Kennzahlen) bleiben offen.
registerWorkspace({
    route: 'ld.opus.workspace',
    fileRoute: 'ld.opus.job',
    privilege: 'ld_opus.viewer',
    privilegePrefix: 'ld_opus.',
    allowedForeign: ['ld_mensura.purchase', 'ld_mensura.viewer'],
    routes: ['ld.opus.shipping', 'ld.opus.setup', 'ld.opus.setupRule', 'ld.opus.metrics'],
    title: 'ld-opus.workspace.title',
    icon: 'regular-printer',
    adminRoute: 'sw.dashboard.index',
    order: 30,
    // Admin-Design 2.3.0: Bearbeiten nur mit ld_opus.worker; mit ld_opus.viewer allein „Nur ansehen“ (Aktionen ausgeblendet)
    editPrivilege: 'ld_opus.worker',
    // Admin-Design 3.0 (DESIGN.md 7.18): Leiste mit den Stationen, die der Benutzer sieht; die Einrichtung unter
    // „Einrichtung“. Einträge, Zähler und Hinweise teilen sich eine Abfrage (navStations); Dienst erst beim Abfragen laden.
    // Welle 5 (DESIGN.md 7.18): „Einrichtung“ heißt in der Leiste „Produktion“ (F1, 22.12.); Einträge tragen ihr Recht (setupPrivilege)
    setupTitle: 'ld-opus.workspace.setupTitle',
    setupPrivilege: 'ld_opus.admin',
    entries: () => navStations().then((stations) => {
        const setupPrivilege = ['ld_opus.admin', 'ld_opus.planner'].find((privilege) => Shopware.Service('acl').can(privilege)) || null;
        return buildEntries(stations, {
            canSetup: !!setupPrivilege,
            setupPrivilege: setupPrivilege || 'ld_opus.admin',
        });
    }),
    counts: () => navStations().then(buildCounts),
    notices: () => navStations().then((stations) => buildNotices(stations, (key, n, values) => Shopware.Snippet.tc(key, n, values))),
});

function navStations() {
    return import('./service/opus-api').then((api) => api.default.navStations());
}

/**
 * 0.18 (Ordo-Vertrag 1.22, DESIGN.md 7.20): Stationstyp `opus.station` meldet Opus selbst (ersetzt Ordos Übergang). Eine
 * Ordo-Station fasst eine oder mehrere Opus-Maschinen zusammen (`config.opusStationIds`): Ziel = erste, Zähler = Summe aus der
 * Opus-Leiste (eine Abfrage). Aktionen für Ordos Seitenleiste: `opus.problem` (Opus-Dialog „Problem melden“) und `opus.open`.
 */
const opusIds = (station) => (station?.config?.opusStationIds || []).map(String);
registerStationType({
    key: 'opus.station',
    plugin: 'LdOpus',
    label: 'ld-opus.stationType.label',
    icon: 'regular-cog',
    kind: 'flow',
    privilege: 'ld_opus.viewer',
    editPrivilege: 'ld_opus.worker',
    list: (station) => (opusIds(station).length ? { name: 'ld.opus.workspace', params: { stationId: opusIds(station)[0] } } : null),
    counts: (stations) => navStations().then((list) => stationTypeCounts(stations, buildCounts(list))),
    actions: () => Promise.resolve([
        { key: 'problem', handlerName: 'opus.problem', handler: (context) => openProblem(context).then((done) => (done === null ? openInOpus(context) : done)) },
        { key: 'specific:opus_open', handlerName: 'opus.open', handler: (context) => openInOpus(context) },
    ]),
});

/**
 * F10 (Benutzer 22.12.2026): Kennzahlen als Station `opus.metrics` für Ordos Chef-Arbeitsplatz (neben „Statistik“). Übersicht ohne
 * Zähler; Server-Seite in OrdoPathSubscriber::onStationTypes.
 */
registerStationType({
    key: 'opus.metrics',
    plugin: 'LdOpus',
    label: 'ld-opus.stationType.metrics',
    icon: 'regular-chart-line',
    kind: 'overview',
    privilege: 'ld_opus.metrics',
    editPrivilege: 'ld_opus.metrics',
    list: () => ({ name: 'ld.opus.metrics' }),
});

/** Akte des Schritts in Opus öffnen (von dort führt die Verpackung in die Versand-Ansicht). */
async function openInOpus(context) {
    const stepId = stepIdOf(context?.stepKey);
    if (!stepId) {
        return false;
    }
    const api = (await import('./service/opus-api')).default;
    const job = await api.stepJob(stepId);
    const step = (job.steps || []).find((s) => s.id === stepId);
    const stationId = step?.station?.id || job.currentStation?.id;
    if (!stationId) {
        return false;
    }
    Shopware.Application.view?.router?.push({ name: 'ld.opus.job', params: { stationId, jobId: job.id } });
    return true;
}
