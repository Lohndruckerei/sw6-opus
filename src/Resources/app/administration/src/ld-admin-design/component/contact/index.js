/* GENERIERT aus ld-admin-design 4.2.0 (275f882) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
import { fillTemplate, mailtoHref, normalizePhone, telHref } from '../../contact';

/**
 * Knöpfe „Mail“ und „Anrufen“ (4.2, DESIGN.md 7.24): Mail öffnet Outlook (`mailto:` mit Empfänger, Betreff, optional Text),
 * Anrufen öffnet Starface (`tel:` mit normalisierter Nummer). Kein Versand aus Shopware; Routine-Mails bleiben Shopware-Mailvorlagen.
 *
 *   <ldd-contact
 *       :email="order.orderCustomer.email" :phone="order.billingAddress.phoneNumber"
 *       :name="customerName" :subject="'Bestellung ' + order.orderNumber"
 *       :body="text"                          // optional, Platzhalter {name} {subject}
 *       @contact="note"                       // { kind: 'mail'|'call', to } – z. B. Eintrag im Protokoll
 *   />
 *
 * Fehlt Adresse oder Nummer, bleibt der Knopf sichtbar, aber gesperrt (Tooltip „Keine Mail-Adresse“ bzw. „Keine Telefonnummer“), damit
 * jede Akte gleich aussieht. `compact`: nur Icons (z. B. in Listenzeilen). `show`: 'both' | 'mail' | 'call'.
 */
export default {
    template: `
<span class="ldd-contact" :class="[lddDesignClass, { 'is--compact': compact }]">
    <a
        v-if="show !== 'call'"
        class="ldd-contact__button"
        :class="{ 'is--disabled': !mailHref }"
        :href="mailHref || undefined"
        :aria-disabled="mailHref ? null : 'true'"
        :aria-label="mailLabel"
        v-tooltip="mailTooltip"
        @click="onClick($event, 'mail', mailHref)"
    >
        <mt-icon name="regular-envelope" size="14px" />
        <span v-if="!compact" class="ldd-contact__text">{{ $tc('ldd-design.contact.mail') }}</span>
    </a>
    <a
        v-if="show !== 'mail'"
        class="ldd-contact__button"
        :class="{ 'is--disabled': !callHref }"
        :href="callHref || undefined"
        :aria-disabled="callHref ? null : 'true'"
        :aria-label="callLabel"
        v-tooltip="callTooltip"
        @click="onClick($event, 'call', callHref)"
    >
        <mt-icon name="regular-phone" size="14px" />
        <span v-if="!compact" class="ldd-contact__text">{{ $tc('ldd-design.contact.call') }}</span>
    </a>
</span>`,

    mixins: [Shopware.Mixin.getByName('ldd-design')],

    emits: ['contact'],

    props: {
        email: { type: [String, Array], default: null },
        phone: { type: String, default: null },
        /** Name des Gegenübers (Tooltip, Platzhalter {name}) */
        name: { type: String, default: '' },
        subject: { type: String, default: '' },
        /** Text für Outlook, optional; Platzhalter {name}, {subject} */
        body: { type: String, default: '' },
        cc: { type: [String, Array], default: null },
        /** Landesvorwahl für Nummern ohne + (Vorgabe Deutschland) */
        country: { type: String, default: '49' },
        compact: { type: Boolean, default: false },
        show: { type: String, default: 'both', validator: (value) => ['both', 'mail', 'call'].includes(value) },
    },

    computed: {
        values() {
            return { name: this.name, subject: this.subject };
        },

        mailHref() {
            return mailtoHref({
                to: this.email,
                cc: this.cc,
                subject: fillTemplate(this.subject, this.values),
                body: fillTemplate(this.body, this.values),
            });
        },

        callHref() {
            return telHref(this.phone, this.country);
        },

        firstEmail() {
            return Array.isArray(this.email) ? this.email[0] : String(this.email || '').split(/[;,]/)[0].trim();
        },

        mailLabel() {
            return this.mailHref
                ? this.$t('ldd-design.contact.mailTo', { to: this.name || this.firstEmail })
                : this.$tc('ldd-design.contact.noMail');
        },

        callLabel() {
            return this.callHref
                ? this.$t('ldd-design.contact.callTo', { to: this.name || this.phone, number: normalizePhone(this.phone, this.country) })
                : this.$tc('ldd-design.contact.noPhone');
        },

        mailTooltip() {
            return { message: this.mailHref ? `${this.mailLabel} (${this.firstEmail})` : this.mailLabel };
        },

        callTooltip() {
            return { message: this.callHref ? `${this.callLabel} (${this.phone})` : this.callLabel };
        },
    },

    methods: {
        onClick(event, kind, href) {
            if (!href) {
                event.preventDefault();

                return;
            }
            this.$emit('contact', { kind, to: kind === 'mail' ? this.firstEmail : normalizePhone(this.phone, this.country) });
        },
    },
};
