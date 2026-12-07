/* GENERIERT aus ld-admin-design 1.7.0 (62281af) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/**
 * Plugin-Markierung, sichtbarer Teil (DESIGN.md 7.11): Rahmen, Namensschilder, „Hilfetext fehlt“, Legende.
 * Wird erst geladen, wenn die Markierung eingeschaltet ist (marker.js); so trägt keine Admin-Seite diesen Code
 * und die Stile mit, solange niemand markiert. Der erste Stand, der geladen wird, zeichnet für alle Plugins.
 */
import './marker.scss';

const ROOT_ATTR = 'data-ld-marker';
const FIELD = '.mt-field, .mt-base-field, .sw-field, .mt-textarea, .mt-select, .sw-select, .mt-switch, .sw-text-editor, .mt-text-editor';
const HELP = '.mt-help-text, .sw-help-text';
const LINKS = '.sw-admin-menu a[href], .sw-tabs a[href], a.sw-tabs-item[href]';
const SCAN_MS = 1000;

const DEFAULT_TEXTS = {
    title: 'Plugin-Markierung',
    missing: 'Hilfetext fehlt',
    missingCount: 'Felder ohne Hilfetext',
    next: 'Nächstes',
    off: 'Ausschalten',
    shortcut: 'Alt+Umschalt+M',
};

export default function createMarkerUi(manager) {
    let marked = new Map();
    let missing = [];
    let nextIndex = 0;
    let timer = null;
    let legend = null;

    const text = (key) => {
        const prefix = manager.plugins[0]?.prefix;
        try {
            const snippet = `${prefix}-design.marker.${key}`;
            const value = Shopware.Snippet.t(snippet);
            if (value && value !== snippet) {
                return value;
            }
        } catch {
            // Snippets noch nicht geladen
        }

        return DEFAULT_TEXTS[key];
    };

    const ownerOf = (element) => element.closest('[data-ld-marker-plugin]');

    function mark(next, element, plugin) {
        next.set(element, plugin);
        if (marked.get(element) === plugin) {
            return;
        }
        element.setAttribute('data-ld-marker-plugin', plugin.label);
        element.style.setProperty('--ld-marker-color', plugin.color);
        if (window.getComputedStyle(element).position === 'static') {
            element.setAttribute('data-ld-marker-relative', '');
        }
    }

    function unmark(element) {
        element.removeAttribute('data-ld-marker-plugin');
        element.removeAttribute('data-ld-marker-relative');
        element.style.removeProperty('--ld-marker-color');
    }

    function scan() {
        const next = new Map();

        manager.plugins.forEach((plugin) => {
            const selector = `[class^="${plugin.prefix}-"], [class*=" ${plugin.prefix}-"]`;
            document.querySelectorAll(selector).forEach((element) => {
                // Im Hauptmenü tragen Shopware-Einträge die Menü-ID als Klasse (z. B. `ld-ordo`) –
                // dort zählt nur der Link (unten), nicht die Klasse.
                if (element.parentElement?.closest(selector)
                    || element.closest('[data-ld-marker-legend], .sw-admin-menu')
                    || element.classList.contains(`${plugin.prefix}-design-switch`)) {
                    return;
                }
                mark(next, element, plugin);
            });

            document.querySelectorAll(LINKS).forEach((link) => {
                const href = (link.getAttribute('href') || '').toLowerCase();
                if (plugin.routes.some((route) => href.includes(route))) {
                    mark(next, link, plugin);
                }
            });
        });

        marked.forEach((plugin, element) => {
            if (!next.has(element)) {
                unmark(element);
            }
        });
        marked = next;

        const found = [];
        document.querySelectorAll(FIELD).forEach((field) => {
            const label = field.querySelector('label');
            const isMissing = !field.parentElement?.closest(FIELD)
                && ownerOf(field)
                && label
                && label.textContent.trim() !== ''
                && !field.querySelector(HELP);

            if (isMissing) {
                found.push(field);
                field.setAttribute('data-ld-marker-missing', '');
                label.setAttribute('data-ld-marker-missing-label', '');
            } else if (field.hasAttribute('data-ld-marker-missing')) {
                field.removeAttribute('data-ld-marker-missing');
                field.querySelector('[data-ld-marker-missing-label]')?.removeAttribute('data-ld-marker-missing-label');
            }
        });
        missing = found;
        renderLegend();
    }

    function clear() {
        marked.forEach((plugin, element) => unmark(element));
        marked = new Map();
        document.querySelectorAll('[data-ld-marker-missing], [data-ld-marker-missing-label]').forEach((element) => {
            element.removeAttribute('data-ld-marker-missing');
            element.removeAttribute('data-ld-marker-missing-label');
        });
        missing = [];
    }

    function showNext() {
        if (missing.length === 0) {
            return;
        }
        nextIndex %= missing.length;
        const field = missing[nextIndex];
        nextIndex += 1;
        field.scrollIntoView({ behavior: 'smooth', block: 'center' });
        field.setAttribute('data-ld-marker-focus', '');
        window.setTimeout(() => field.removeAttribute('data-ld-marker-focus'), 1600);
    }

    function renderLegend() {
        if (!manager.active) {
            legend?.remove();
            legend = null;

            return;
        }

        if (!legend) {
            legend = document.createElement('div');
            legend.setAttribute('data-ld-marker-legend', '');
            legend.setAttribute('role', 'status');
            legend.addEventListener('click', (event) => {
                const action = event.target.closest('[data-action]')?.getAttribute('data-action');
                if (action === 'next') {
                    showNext();
                } else if (action === 'off') {
                    manager.toggle(false);
                }
            });
            document.body.appendChild(legend);
        }

        const counts = new Map();
        marked.forEach((plugin) => counts.set(plugin, (counts.get(plugin) ?? 0) + 1));
        const escape = (value) => String(value).replace(/[&<>"]/g, (c) => `&#${c.charCodeAt(0)};`);

        const html = `
<div data-ld-marker-legend-title>${escape(text('title'))}</div>
${[...manager.plugins].sort((a, b) => a.label.localeCompare(b.label)).map((plugin) => `
<div data-ld-marker-legend-row${counts.has(plugin) ? '' : ' data-ld-marker-legend-idle'}>
    <span data-ld-marker-legend-dot style="background:${plugin.color}"></span>${escape(plugin.label)}
</div>`).join('')}
<div data-ld-marker-legend-row data-ld-marker-legend-missing>
    <span data-ld-marker-legend-dash></span>${escape(text('missingCount'))}: <b>${missing.length}</b>
    ${missing.length ? `<button type="button" data-action="next">${escape(text('next'))}</button>` : ''}
</div>
<button type="button" data-action="off" data-ld-marker-legend-off>${escape(text('off'))} · ${escape(text('shortcut'))}</button>`;

        // Nur bei Änderung neu zeichnen, damit Hover und Klicks nicht jede Sekunde verloren gehen.
        if (legend.ldHtml !== html) {
            legend.innerHTML = html;
            legend.ldHtml = html;
        }
    }

    function apply() {
        const html = document.documentElement;
        if (manager.active) {
            html.setAttribute(ROOT_ATTR, '');
            html.style.setProperty('--ld-marker-missing-text', JSON.stringify(` ⚠ ${text('missing')}`));
            scan();
            timer ??= window.setInterval(scan, SCAN_MS);
        } else {
            html.removeAttribute(ROOT_ATTR);
            window.clearInterval(timer);
            timer = null;
            clear();
            renderLegend();
        }
    }

    return { apply, scan };
}
