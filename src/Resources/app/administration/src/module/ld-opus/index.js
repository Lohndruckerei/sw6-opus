import './acl';
import './opus.scss';
import { installWorkspaceGuard } from './workspace-guard';

Shopware.Component.register('lu-info-card', () => import('./component/lu-info-card'));
Shopware.Component.register('lu-job-card', () => import('./component/lu-job-card'));
Shopware.Component.register('lu-finish-modal', () => import('./component/lu-finish-modal'));
Shopware.Component.register('lu-station-view', () => import('./component/lu-station-view'));
Shopware.Component.register('lu-job-file', () => import('./component/lu-job-file'));
Shopware.Component.register('lu-job-search', () => import('./component/lu-job-search'));
Shopware.Component.register('lu-workspace', () => import('./page/lu-workspace'));

const COLOR = '#0B6E79';

/**
 * Eigener Hauptmenüpunkt „Opus“ (interne Produktion). Wie Ordo type 'core', weil Shopware Plugin-Module nicht auf
 * die erste Menüebene lässt. Die Arbeitsoberfläche ist ein Vollbild ohne Shopware-Menü (coreRoute):
 *   /opus                         Stationsauswahl
 *   /opus/:stationId              Stationsansicht (wartet / in Arbeit / fertig)
 *   /opus/:stationId/job/:jobId   Job-Akte
 * Pflege von Stationen und Routing-Regeln folgt mit Admin-API 0.2 (docs/contract/).
 */
Shopware.Module.register('ld-opus', {
    type: 'core',
    name: 'ld-opus',
    title: 'ld-opus.general.mainMenuItem',
    description: 'ld-opus.general.description',
    color: COLOR,
    icon: 'regular-printer',

    routes: {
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
    },

    navigation: [
        {
            id: 'ld-opus',
            label: 'ld-opus.general.mainMenuItem',
            color: COLOR,
            icon: 'regular-printer',
            path: 'ld.opus.workspace',
            privilege: 'ld_opus.viewer',
            position: 16,
        },
    ],
});

installWorkspaceGuard();
