/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
import { fillTemplate, mailtoPlan, normalizePhone, telHref } from '../../contact';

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
 * Textbausteine (4.3): `templates` = [{ key, label, subject?, body }] (vom Server fertig ersetzt). Dann ist „Mail“ ein Knopf mit Menü
 * („Ohne Text“ zuerst); `subject` des Bausteins überschreibt den Betreff. `@contact` trägt zusätzlich `template` (key). Ist die Adresse mit Text
 * zu lang (> 1800 Zeichen), öffnet Outlook ohne Text und der volle Text liegt in der Zwischenablage (Hinweis „mit Strg+V einfügen“).
 *
 * Fehlt Adresse oder Nummer, bleibt der Knopf sichtbar, aber gesperrt (Tooltip „Keine Mail-Adresse“ bzw. „Keine Telefonnummer“), damit
 * jede Akte gleich aussieht. `compact`: nur Icons (z. B. in Listenzeilen). `show`: 'both' | 'mail' | 'call'.
 */
export default {
    template: `
<span class="ldd-contact" :class="[lddDesignClass, { 'is--compact': compact }]">
    <span v-if="show !== 'call'" class="ldd-contact__mail">
        <a
            class="ldd-contact__button"
            :class="{ 'is--disabled': !mailHref }"
            :href="hasTemplates ? undefined : (mailHref || undefined)"
            :role="hasTemplates ? 'button' : null"
            :aria-haspopup="hasTemplates ? 'menu' : null"
            :aria-expanded="hasTemplates ? (menuOpen ? 'true' : 'false') : null"
            :aria-disabled="mailHref ? null : 'true'"
            :aria-label="mailLabel"
            v-tooltip="mailTooltip"
            @click="onMailClick($event)"
        >
            <mt-icon name="regular-envelope" size="14px" />
            <span v-if="!compact" class="ldd-contact__text">{{ $tc('ldd-design.contact.mail') }}</span>
            <mt-icon v-if="hasTemplates && mailHref" name="regular-chevron-down-xs" size="10px" />
        </a>
        <div v-if="menuOpen" class="ldd-contact__menu" role="menu">
            <button type="button" role="menuitem" class="ldd-contact__menu-item" @click="send(null)">{{ $tc('ldd-design.contact.withoutText') }}</button>
            <button
                v-for="template in templates"
                :key="template.key"
                type="button"
                role="menuitem"
                class="ldd-contact__menu-item"
                @click="send(template)"
            >{{ template.label }}</button>
        </div>
    </span>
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
        /** Textbausteine [{ key, label, subject?, body }], vom Server fertig ersetzt (4.3) */
        templates: { type: Array, default: () => [] },
        /** Landesvorwahl für Nummern ohne + (Vorgabe Deutschland) */
        country: { type: String, default: '49' },
        compact: { type: Boolean, default: false },
        show: { type: String, default: 'both', validator: (value) => ['both', 'mail', 'call'].includes(value) },
    },

    data() {
        return { menuOpen: false };
    },

    computed: {
        hasTemplates() {
            return this.templates.length > 0;
        },

        values() {
            return { name: this.name, subject: this.subject };
        },

        plan() {
            return this.planFor(null);
        },

        mailHref() {
            return this.plan.href;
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

    created() {
        document.addEventListener('click', this.onDocumentClick);
        document.addEventListener('keydown', this.onKeydown);
    },

    beforeUnmount() {
        document.removeEventListener('click', this.onDocumentClick);
        document.removeEventListener('keydown', this.onKeydown);
    },

    methods: {
        planFor(template) {
            const subject = fillTemplate(template && template.subject ? template.subject : this.subject, this.values);
            const body = template ? template.body : fillTemplate(this.body, this.values);

            return mailtoPlan({ to: this.email, cc: this.cc, subject, body });
        },

        onMailClick(event) {
            event.preventDefault();
            if (!this.mailHref) {
                return;
            }
            if (this.hasTemplates) {
                this.menuOpen = !this.menuOpen;

                return;
            }
            this.send(null);
        },

        send(template) {
            this.menuOpen = false;
            const plan = this.planFor(template);
            if (!plan.href) {
                return;
            }
            if (plan.clipboard) {
                Promise.resolve(navigator.clipboard?.writeText(plan.clipboard)).catch(() => null);
                Shopware.Store.get('notification')?.createNotification?.({
                    variant: 'info',
                    message: this.$tc('ldd-design.contact.clipboard'),
                });
            }
            this.$emit('contact', { kind: 'mail', to: this.firstEmail, template: template ? template.key : null });
            window.location.href = plan.href;
        },

        onDocumentClick(event) {
            if (this.menuOpen && !event.target?.closest?.('.ldd-contact__mail')) {
                this.menuOpen = false;
            }
        },

        onKeydown(event) {
            if (event.key === 'Escape') {
                this.menuOpen = false;
            }
        },

        onClick(event, kind, href) {
            if (!href) {
                event.preventDefault();

                return;
            }
            this.$emit('contact', { kind, to: kind === 'mail' ? this.firstEmail : normalizePhone(this.phone, this.country) });
        },
    },
};
