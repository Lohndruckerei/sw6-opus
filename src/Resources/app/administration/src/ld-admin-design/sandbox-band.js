/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/**
 * Sandbox-Band (ab 4.5.0, DESIGN.md 7.32): gelbes Band „SANDBOX – nur Test“, fest oben in der Mitte über jeder Seite
 * der Administration, klickt nicht dazwischen. Je Seite nur ein Band, auch wenn mehrere Plugins es melden.
 *
 * Jedes Plugin meldet sich mit seinem eigenen Schalter an:
 *   registerSandboxBand({ key: 'vectura', isActive: async () => boolean, help: 'Text für den Tooltip' });
 * `isActive` fragt der Baustein nach der Anmeldung, bei Seitenwechseln (höchstens einmal je Minute) und kurz nach dem Start
 * ab. Das Band erscheint, sobald eine Quelle `true` meldet; die Hilfetexte aller aktiven Quellen stehen im Tooltip.
 * Zustand und Zeitgeber teilen sich alle Plugin-Kopien über window.ldAdminSandbox (der erste geladene Stand startet sie).
 */
const BAND_ID = 'ldd-sandbox-band';
// Am <html>, solange das Band steht: Die Kopfzeilen machen ihm Platz (design.scss, 4.25.7)
const ROOT_CLASS = 'ldd-has-sandbox';
const CHECK_EVERY = 60000;

function state() {
    if (!window.ldAdminSandbox) {
        window.ldAdminSandbox = { sources: {}, started: false, lastCheck: 0, active: {} };
    }

    return window.ldAdminSandbox;
}

// Shopware.Snippet.t ab 6.7; fehlt der Text, bleibt der Schlüssel stehen – dann der feste Text
function bandText() {
    const value = Shopware.Snippet?.t?.('ldd-design.sandbox.band');

    return value && value !== 'ldd-design.sandbox.band' ? value : 'SANDBOX – nur Test';
}

function render() {
    const { sources, active } = state();
    const helps = Object.keys(active).filter((key) => active[key]).map((key) => sources[key]?.help).filter(Boolean);
    const anyActive = Object.values(active).some(Boolean);
    const existing = document.getElementById(BAND_ID);
    document.documentElement.classList.toggle(ROOT_CLASS, anyActive);
    if (!anyActive) {
        existing?.remove();

        return;
    }
    const band = existing || document.createElement('div');
    band.id = BAND_ID;
    band.className = 'ldd-sandbox-band';
    band.setAttribute('role', 'status');
    band.textContent = bandText();
    band.title = helps.join('\n');
    if (!existing) {
        // Farben wie die Warn-Tokens des Admin-Designs (--ldd-warn*), hier fest, weil das Band außerhalb der Design-Wurzel liegt.
        Object.assign(band.style, {
            position: 'fixed',
            top: '0',
            left: '50%',
            transform: 'translateX(-50%)',
            zIndex: '100000',
            padding: '0 18px 1px',
            background: '#fbaf18',
            color: '#3d2600',
            border: '1px solid #975a00',
            borderTop: 'none',
            borderRadius: '0 0 6px 6px',
            font: '700 12px/17px Inter, -apple-system, sans-serif',
            whiteSpace: 'nowrap',
            letterSpacing: '0.06em',
            boxShadow: '0 2px 6px rgba(0, 0, 0, 0.15)',
            pointerEvents: 'none',
        });
        document.body.appendChild(band);
    }
}

async function check() {
    const shared = state();
    try {
        if (!Shopware.Service('loginService')?.isLoggedIn()) {
            shared.active = {};
            render();

            return;
        }
        shared.lastCheck = Date.now();
        await Promise.all(Object.entries(shared.sources).map(async ([key, source]) => {
            try {
                shared.active[key] = (await source.isActive()) === true;
            } catch {
                shared.active[key] = false; // ohne Antwort kein Band
            }
        }));
        render();
    } catch {
        // ohne Antwort kein Band
    }
}

function start() {
    const shared = state();
    if (shared.started) {
        return;
    }
    shared.started = true;
    // Nach dem Start und bei Seitenwechseln prüfen (nach der Anmeldung sofort, sonst höchstens einmal je Minute)
    window.addEventListener('hashchange', () => {
        if (shared.lastCheck === 0 || Date.now() - shared.lastCheck > CHECK_EVERY) {
            check();
        }
    });
    window.setTimeout(check, 1500);
}

/** Meldet die Sandbox-Quelle eines Plugins an; eine erneute Anmeldung mit demselben `key` ersetzt die alte. */
export function registerSandboxBand({ key, isActive, help = '' } = {}) {
    if (!key || typeof isActive !== 'function') {
        return;
    }
    const shared = state();
    const known = !!shared.sources[key];
    shared.sources[key] = { isActive, help };
    start();
    if (known || shared.lastCheck > 0) {
        check();
    }
}

/** Nur zum Prüfen: Band sofort neu abfragen. */
export function refreshSandboxBand() {
    return check();
}
