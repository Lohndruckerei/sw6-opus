/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/**
 * Hilfemodus (DESIGN.md 7.21, ab 4.1): „mehr Erklärung“ für neue Mitarbeiter, je Benutzer ein- und ausschaltbar.
 * Ein gemeinsamer Zustand `window.ldAdminHelp` (unabhängig von der Vue-Version, jedes Plugin bringt dieselbe Kopie mit);
 * Komponenten binden `helpMixin` ein und lesen `lddHelpMode`. Gespeichert wird je Benutzer in `user_config`
 * (`ld.design.help` = `{ active: bool }`), zusätzlich im Browser, damit die Seite sofort richtig aufgebaut wird.
 */
const CONFIG_KEY = 'ld.design.help';

function storageKey() {
    const user = Shopware.Store.get('session').currentUser;

    return `ld-admin-help.${user ? user.id : 'x'}`;
}

function readLocal() {
    try {
        return window.localStorage.getItem(storageKey()) === '1';
    } catch {
        return false;
    }
}

function createState() {
    const listeners = new Set();
    let loaded = false;
    const state = {
        active: false,

        /** Beim ersten Aufruf je Seite: Stand aus dem Browser, dann aus user_config nachladen. */
        init() {
            if (loaded) {
                return;
            }
            loaded = true;
            state.active = readLocal();
            Promise.resolve(Shopware.Service('userConfigService')?.search?.([CONFIG_KEY]))
                .then((response) => {
                    const stored = response?.data?.data?.[CONFIG_KEY] ?? response?.data?.[CONFIG_KEY];
                    if (stored && typeof stored.active === 'boolean' && stored.active !== state.active) {
                        state.set(stored.active, false);
                    }
                })
                .catch(() => null);
        },

        set(active, persist = true) {
            state.active = !!active;
            listeners.forEach((listener) => listener(state.active));
            if (!persist) {
                return;
            }
            try {
                window.localStorage.setItem(storageKey(), state.active ? '1' : '0');
            } catch {
                // ohne Speicher gilt die Wahl bis zum Neuladen
            }
            Promise.resolve(Shopware.Service('userConfigService')?.upsert?.({ [CONFIG_KEY]: { active: state.active } })).catch(() => null);
        },

        toggle() {
            state.set(!state.active);
        },

        subscribe(listener) {
            listeners.add(listener);

            return () => listeners.delete(listener);
        },
    };

    return state;
}

export function help() {
    if (!window.ldAdminHelp) {
        window.ldAdminHelp = createState();
    }
    window.ldAdminHelp.init();

    return window.ldAdminHelp;
}

/** Mixin: `lddHelpMode` (reaktiv) und `lddToggleHelp()`. */
export const helpMixin = {
    data() {
        return { lddHelpMode: help().active };
    },

    created() {
        this.lddHelpOff = help().subscribe((active) => {
            this.lddHelpMode = active;
        });
    },

    beforeUnmount() {
        this.lddHelpOff?.();
    },

    methods: {
        lddToggleHelp() {
            help().toggle();
        },
    },
};
