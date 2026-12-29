/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
import { isFileWindow, isWindowQuery, openFileWindow, workspaces } from '../../workspace';

/**
 * Shopware-Seite im Arbeitsplatz-Rahmen (4.2, DESIGN.md 7.22). Setzt `index.js` über die Überschreibung von `sw-desktop` um die
 * `<router-view>`, wenn `window.ldAdminWorkspaces.frameFor(route)` eine Anmeldung liefert (registerFramedPage). Plugins nutzen den
 * Baustein nicht selbst.
 *
 * - Leiste, Pfad („Arbeitsplatz › Station › Bestellung 10023“), Glocke und Nur ansehen aus `ldd-workspace-frame` (Prop `embedded`).
 * - Ausgeblendet: Shopware-Suchleiste und obere Leiste, Zurück-Knopf der Smart-Bar, nicht freigegebene Reiter (`tabs`), Karten außerhalb
 *   von `cards` und alles aus `hide`. Die Smart-Bar mit Speichern/Bearbeiten und alle Modale bleiben (Shopware-Kern).
 * - Kopfleiste: „In neuem Fenster öffnen“ (Akten-Fenster, zweiter Bildschirm) und für Chef/Admin „Volle Shopware-Ansicht“.
 * - Im Akten-Fenster schlank (ohne Leiste).
 */
export default {
    template: `
<ldd-workspace-frame
    class="ldd-page-frame"
    :route="workspaceRoute"
    :title="workspaceTitle"
    :icon="page.icon || 'regular-file-text'"
    :file-title="fileTitle"
    :embedded="true"
    :slim="slim"
    :station-id="state.station || null"
    :station-ws="state.ws || null"
    :design-switch="true"
>
    <template #actions>
        <button
            v-if="!slim && page.newWindow !== false"
            type="button"
            class="ldd-page-frame__action"
            v-tooltip="$tc('ldd-design.frame.openWindowHelp')"
            @click="openWindow"
        >
            <mt-icon name="regular-external-link" size="14px" />
            <span class="ldd-page-frame__action-text">{{ $tc('ldd-design.frame.openWindow') }}</span>
        </button>
        <button
            v-if="canFullView"
            type="button"
            class="ldd-page-frame__action"
            v-tooltip="$tc('ldd-design.frame.fullViewHelp')"
            @click="fullView"
        >
            <mt-icon name="regular-expand" size="14px" />
            <span class="ldd-page-frame__action-text">{{ $tc('ldd-design.frame.fullView') }}</span>
        </button>
    </template>
    <div ref="page" class="ldd-page-frame__page">
        <ldd-view-note v-if="page.notice" :sentence="$tc('ldd-design.viewNote.adminOnly')" />
        <slot v-else />
    </div>
</ldd-workspace-frame>`,

    props: {
        /** Anmeldung aus registerFramedPage */
        page: { type: Object, required: true },
    },

    data() {
        return {
            fileTitle: null,
            titleFor: null,
            state: workspaces()?.frameState?.() || {},
            observer: null,
            pending: 0,
            off: null,
        };
    },

    computed: {
        registry() {
            return workspaces();
        },

        slim() {
            return isFileWindow() || isWindowQuery(this.$route?.query || {});
        },

        /** Arbeitsplatz, in dessen Rahmen die Seite steht: aus der Anmeldung, sonst der Startziel-Arbeitsplatz des Benutzers. */
        workspace() {
            // Einrichtung (7.48): kein Arbeitsplatz, damit weder „Nur ansehen“ noch ein fremder Pfad erscheint
            if (this.page.setup || this.page.notice) {
                return null;
            }
            const list = this.registry?.allowed() || [];
            const wanted = this.page.workspace || this.state.workspace;

            return list.find((item) => item.route === wanted) || this.registry?.home?.() || list[0] || null;
        },

        workspaceRoute() {
            return this.workspace?.route || this.page.workspace || this.$route.name;
        },

        workspaceTitle() {
            if (this.page.setup) {
                return this.$tc('ldd-design.workspace.setup');
            }
            // „Keine Berechtigung“ (7.48): die Seite muss keine Einrichtung sein, deshalb ein neutraler Titel
            if (this.page.notice) {
                return this.$tc('ldd-design.workspace.noAccess');
            }

            return this.workspace ? this.$tc(this.workspace.title) : this.label;
        },

        label() {
            const label = this.page.label;

            return label && /^[a-z0-9-]+(\.[A-Za-z0-9_-]+)+$/.test(label) ? this.$tc(label) : (label || '');
        },

        canFullView() {
            return !this.slim && !!this.registry?.canFullView?.();
        },
    },

    watch: {
        // Neuer Titel bei neuer Akte (andere ID), nicht bei jedem Reiterwechsel
        '$route.params': {
            deep: true,
            handler() {
                this.loadTitle();
            },
        },
    },

    created() {
        this.loadTitle();
        this.off = this.registry?.onFrameChange?.(() => {
            this.state = this.registry.frameState();
        }) ?? null;
    },

    mounted() {
        this.apply();
        if (window.MutationObserver && this.$refs.page) {
            this.observer = new MutationObserver(() => this.schedule());
            this.observer.observe(this.$refs.page, { childList: true, subtree: true });
        }
    },

    beforeUnmount() {
        this.observer?.disconnect();
        window.cancelAnimationFrame(this.pending);
        this.off?.();
    },

    methods: {
        loadTitle() {
            const key = JSON.stringify(this.$route.params || {});
            if (this.titleFor === key) {
                return;
            }
            this.titleFor = key;
            this.fileTitle = this.label || null;
            if (typeof this.page.title !== 'function') {
                return;
            }
            Promise.resolve()
                .then(() => this.page.title(this.$route))
                .then((title) => {
                    if (this.titleFor === key && title) {
                        this.fileTitle = String(title);
                    }
                })
                .catch(() => null);
        },

        schedule() {
            if (this.pending) {
                return;
            }
            this.pending = window.requestAnimationFrame(() => {
                this.pending = 0;
                this.apply();
            });
        },

        /** Reiter, Karten und Teile ausblenden (Klasse `ldd-is-hidden`); läuft nach jeder Änderung im DOM der Seite. */
        apply() {
            const root = this.$refs.page;
            if (!root) {
                return;
            }
            const hide = (element, hidden) => element.classList.toggle('ldd-is-hidden', hidden);
            const tabs = Array.isArray(this.page.tabs) && this.page.tabs.length ? this.page.tabs : null;
            if (tabs) {
                root.querySelectorAll('.sw-tabs-item[href]').forEach((element) => {
                    const href = element.getAttribute('href') || '';
                    let name = null;
                    try {
                        name = this.$router.resolve(href.replace(/^#/, '')).name;
                    } catch {
                        name = null;
                    }
                    hide(element, !!name && !tabs.includes(name));
                });
            }
            const cards = Array.isArray(this.page.cards) ? this.page.cards : null;
            if (cards) {
                const all = [...root.querySelectorAll('.sw-page__main-content .mt-card, .sw-page__main-content .sw-card')];
                all.filter((card) => !card.parentElement?.closest('.mt-card, .sw-card')).forEach((card) => {
                    const allowed = cards.some((selector) => {
                        try {
                            return card.matches(selector) || !!card.querySelector(selector) || !!card.closest(selector);
                        } catch {
                            return false;
                        }
                    });
                    hide(card, !allowed);
                });
            }
            (this.page.hide || []).forEach((selector) => {
                try {
                    root.querySelectorAll(selector).forEach((element) => hide(element, true));
                } catch {
                    // ungültiger Selektor: übergehen
                }
            });
        },

        openWindow() {
            openFileWindow({ name: this.$route.name, params: this.$route.params, query: this.$route.query });
        },

        /** Volle Shopware-Ansicht (Chef, Admin): Merker aus, dieselbe Seite ohne Rahmen. */
        fullView() {
            this.registry?.setFrameState({ on: false });
            this.$router.replace({ name: this.$route.name, params: this.$route.params, query: { ...this.$route.query, ldd: 'full' } });
        },
    },
};
