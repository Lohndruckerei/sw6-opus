/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/**
 * Mail und Anrufen (4.2, DESIGN.md 7.24): persönliche Kommunikation läuft über Outlook (`mailto:`) und Starface (`tel:`), geöffnet aus
 * der Akte. Shopware verschickt nur Routine-Mails (Konzept §11.1). Baustein `ldd-contact`; die Hilfen hier für eigene Knöpfe.
 *
 *   import { mailtoHref, telHref } from './ld-admin-design/contact';
 *   mailtoHref({ to: 'kunde@example.de', subject: 'Bestellung 10023', body: 'Guten Tag …' })
 *   telHref('0711 / 123 45-6')   → 'tel:+49711123456'
 */

/** Outlook und Windows kürzen längere mailto-Adressen oder öffnen sie nicht; der Text wird davor gekürzt. */
const MAILTO_MAX = 1900;

const enc = (value) => encodeURIComponent(String(value ?? ''));

/** Mehrere Adressen als Liste oder durch Komma/Semikolon getrennt → bereinigte Liste. */
function addresses(value) {
    const list = Array.isArray(value) ? value : String(value || '').split(/[;,]/);

    return list.map((item) => String(item || '').trim()).filter((item) => /^[^\s@]+@[^\s@]+$/.test(item));
}

/**
 * `mailto:`-Adresse für Outlook. Leere Teile fallen weg; der Text wird gekürzt (… am Ende), damit die Adresse unter ~2000 Zeichen bleibt.
 * @returns {string|null} null ohne gültigen Empfänger
 */
export function mailtoHref({ to, cc = null, bcc = null, subject = '', body = '' } = {}) {
    const recipients = addresses(to);
    if (!recipients.length) {
        return null;
    }
    const head = `mailto:${recipients.map((item) => encodeURIComponent(item).replace(/%40/g, '@')).join(',')}`;
    const params = [];
    if (addresses(cc).length) {
        params.push(`cc=${addresses(cc).map(enc).join(',')}`);
    }
    if (addresses(bcc).length) {
        params.push(`bcc=${addresses(bcc).map(enc).join(',')}`);
    }
    if (subject) {
        params.push(`subject=${enc(subject)}`);
    }
    let href = params.length ? `${head}?${params.join('&')}` : head;
    if (body) {
        const sep = params.length ? '&' : '?';
        let text = String(body).replace(/\r?\n/g, '\r\n');
        let encoded = enc(text);
        while (href.length + sep.length + 5 + encoded.length > MAILTO_MAX && text.length > 0) {
            text = `${text.slice(0, Math.max(0, text.length - Math.ceil(text.length / 10) - 1))}…`;
            encoded = enc(text);
            if (text === '…') {
                break;
            }
        }
        href += `${sep}body=${encoded}`;
    }

    return href;
}

/**
 * Telefonnummer für `tel:` (Starface als Protokoll-Handler): nur Ziffern und führendes +. 00 → +, führende 0 → +<Landesvorwahl>.
 * „0711 / 123 45-6“ → „+49711123456“, „+49 (0) 711 12345“ → „+4971112345“.
 * @returns {string|null} null ohne verwertbare Nummer
 */
export function normalizePhone(phone, country = '49') {
    let raw = String(phone || '').trim();
    if (!raw) {
        return null;
    }
    raw = raw.replace(/\(0\)/g, '');
    let digits = raw.replace(/[^\d+]/g, '').replace(/(?!^)\+/g, '');
    if (digits.startsWith('00')) {
        digits = `+${digits.slice(2)}`;
    } else if (digits.startsWith('0')) {
        digits = `+${country}${digits.slice(1)}`;
    } else if (!digits.startsWith('+') && digits.length > 6 && country && digits.startsWith(country)) {
        digits = `+${digits}`;
    }

    return digits.replace(/\D/g, '').length >= 3 ? digits : null;
}

export function telHref(phone, country = '49') {
    const number = normalizePhone(phone, country);

    return number ? `tel:${number}` : null;
}

/** Text mit Platzhaltern {name} füllen (Betreff, Textbaustein). Unbekannte bleiben leer. */
export function fillTemplate(text, values = {}) {
    return String(text || '').replace(/\{(\w+)\}/g, (match, key) => (values[key] ?? ''));
}

/** Ab dieser Länge der vollständigen mailto-Adresse öffnet Outlook ohne Text, der Text liegt in der Zwischenablage (4.3). */
export const MAILTO_CLIPBOARD_LIMIT = 1800;

/**
 * Plan für eine Mail mit Text (4.3): passt die vollständige Adresse unter die Grenze, ist `href` mit Text und `clipboard` null.
 * Sonst ist `href` ohne Text und `clipboard` der volle Text (der Knopf kopiert ihn und weist darauf hin). Kein stilles Kürzen.
 * @returns {{ href: string|null, clipboard: string|null }}
 */
export function mailtoPlan({ to, cc = null, bcc = null, subject = '', body = '' } = {}) {
    const full = mailtoHref({ to, cc, bcc, subject, body });
    if (!full || !body) {
        return { href: full, clipboard: null };
    }
    const bare = mailtoHref({ to, cc, bcc, subject, body: '' });
    const withText = bare + (bare.includes('?') ? '&' : '?') + `body=${enc(String(body).replace(/\r?\n/g, '\r\n'))}`;
    if (withText.length <= MAILTO_CLIPBOARD_LIMIT) {
        return { href: withText, clipboard: null };
    }

    return { href: bare, clipboard: String(body) };
}
