/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/**
 * „Verschieben“ (4.20, DESIGN.md 7.51, Ordo-Vertrag 1.52 §5.34): Aufrufe, Ereignis „etwas wurde verschoben“ und der
 * Rückgängig-Balken. Der Balken hängt an <body>, damit er bleibt, wenn die Zeile nach dem Verschieben aus der Liste verschwindet.
 *
 *   import { onMoved } from '../../ld-admin-design/move';
 *   created() { this.offMoved = onMoved(() => this.load()); },   // Liste neu laden (auch nach Rückgängig und „Zurückgeben“)
 *   beforeUnmount() { this.offMoved(); },
 */
import { apiClient } from './api';
import { workspaces } from './workspace';

const EVENT = 'ldd-moved';
const BAR_ID = 'ldd-move-bar';
const BAR_MS = 30000;

export function moveClient() {
    return apiClient('/_action/ld-ordo');
}

/**
 * Läuft das Rückgängig derselben Verschiebung an anderer Stelle (Kennzeichen), ist „Rückgängig“ im Balken gesperrt, damit nicht
 * zweimal zurückgenommen wird. Zurück kommt die Freigabe für den Fehlerfall; bei Erfolg schließt `announceMoved` den Balken.
 */
export function holdMoveBar(moveId) {
    const bar = document.getElementById(BAR_ID);
    const button = bar?.lddMoveIds?.includes(moveId) ? bar.querySelector('.ldd-move-bar__undo') : null;
    if (!button) {
        return () => {};
    }
    button.disabled = true;

    return () => { button.disabled = false; };
}

/** Meldet, dass sich etwas verschoben hat (`type`: move | undo | return): Zähler der Leiste neu, Listen laden neu. */
export function announceMoved(detail) {
    // „Rückgängig“/„Zurückgeben“ an anderer Stelle: Der Balken derselben Verschiebung ist überholt
    if (detail?.moveId && document.getElementById(BAR_ID)?.lddMoveIds?.includes(detail.moveId)) {
        closeMoveBar();
    }
    workspaces()?.refresh?.();
    window.dispatchEvent(new CustomEvent(EVENT, { detail }));
}

export function onMoved(handler) {
    const listener = (event) => handler(event.detail);
    window.addEventListener(EVENT, listener);

    return () => window.removeEventListener(EVENT, listener);
}

export function closeMoveBar() {
    const bar = document.getElementById(BAR_ID);
    if (bar) {
        window.clearTimeout(bar.lddTimer);
        bar.remove();
    }
}

/**
 * „Verschoben an Mimaki B · Rückgängig“. `onUndo` gibt ein Promise; scheitert es, bleibt der Balken mit dem Fehlertext stehen.
 * @param {{ text: string, moveIds?: string[], undoLabel?: string, onUndo?: Function, undoneText?: string, closeLabel: string, errorText?: Function }} options
 */
export function showMoveBar({ text, undoLabel, onUndo, undoneText, closeLabel, errorText, moveIds = [] }) {
    closeMoveBar();
    const bar = document.createElement('div');
    bar.id = BAR_ID;
    bar.lddMoveIds = moveIds;
    bar.className = 'ldd-move-bar';
    bar.setAttribute('role', 'status');
    const label = document.createElement('span');
    label.className = 'ldd-move-bar__text';
    label.textContent = text;
    bar.append(label);
    // Nach dem Ergebnis hält nichts mehr an: Fällt der Knopf unter dem Zeiger weg, meldet der Browser sonst
    // mouseleave/mouseenter und der Balken bleibt stehen (Ordo, 29.12.)
    let done = false;
    const pause = () => {
        if (!done) {
            window.clearTimeout(bar.lddTimer);
        }
    };
    const arm = (ms = BAR_MS) => {
        window.clearTimeout(bar.lddTimer);
        bar.lddTimer = window.setTimeout(closeMoveBar, ms);
    };
    const button = (caption, className, handler) => {
        const element = document.createElement('button');
        element.type = 'button';
        element.className = className;
        element.textContent = caption;
        element.addEventListener('click', handler);
        bar.append(element);

        return element;
    };
    if (onUndo) {
        const undo = button(undoLabel, 'ldd-move-bar__undo', () => {
            undo.disabled = true;
            window.clearTimeout(bar.lddTimer);
            Promise.resolve()
                .then(onUndo)
                .then(() => {
                    label.textContent = undoneText || text;
                    done = true;
                    undo.remove();
                    arm(5000);
                })
                .catch((error) => {
                    bar.classList.add('is--error');
                    label.textContent = errorText ? errorText(error) : String(error?.message || error);
                    done = true;
                    window.clearTimeout(bar.lddTimer);
                    undo.remove();
                });
        });
    }
    button('×', 'ldd-move-bar__close', closeMoveBar).setAttribute('aria-label', closeLabel);
    bar.addEventListener('mouseenter', pause);
    bar.addEventListener('mouseleave', () => {
        if (!done) {
            arm();
        }
    });
    bar.addEventListener('focusin', pause);
    document.body.append(bar);
    arm();

    return bar;
}
