/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/**
 * Hinweiszeile „Ansehen ohne Recht“ (DESIGN.md 7.46, ab 4.15, Volltest 2 A-5/A-10/A-38): sagt, **dass** man nur ansieht und **wer**
 * bearbeiten darf, ohne technischen Rechtetext und ohne stille Umleitung. Steht oben auf der Seite, unter dem Stationskopf.
 *
 *   <ldd-view-note v-if="!canEdit" :who="$tc('lo.roles.logistics')" />                   → „Du siehst diese Station nur an. Bearbeiten darf Logistik.“
 *   <ldd-view-note :station="station.title" who="Logistik" action="die Versandart umzustellen" />
 *
 * Fehlt das Recht für einen Teil der Seite, steht dort statt einer leeren Karte ein Satz (`subject`):
 *   <ldd-view-note subject="Zahlung" who="Buchhaltung" />                              → „Zahlung: nur mit Recht Buchhaltung.“
 *
 * Mit `inline` (kleine Zeile statt Banner) für ausgegraute Knöpfe: Tooltip „Nur {who} kann {action}.“ .
 */
export default {
    template: `
<div class="ldd-view-note" :class="{ 'is--inline': inline }" role="note">
    <mt-icon name="regular-eye" size="16px" class="ldd-view-note__icon" />
    <span class="ldd-view-note__text">{{ text }}</span>
</div>`,

    props: {
        /** Wer bearbeiten darf (Rolle oder Arbeitsplatz in Alltagssprache), z. B. „Logistik“ */
        who: { type: String, default: '' },
        /** Name der Station, wenn der Satz sie nennen soll („Du siehst Verpackung nur an.“) */
        station: { type: String, default: '' },
        /** Was nur diese Rolle darf („die Versandart umzustellen“); macht aus der Zeile den Einzelsatz „Nur {who} kann {action}.“ */
        action: { type: String, default: '' },
        /** Teil der Seite, für den das Recht fehlt („Zahlung“); Satz „{subject}: nur mit Recht {who}.“ */
        subject: { type: String, default: '' },
        /** Fertiger Satz, wenn keines der Muster passt (4.19.3) */
        sentence: { type: String, default: '' },
        inline: { type: Boolean, default: false },
    },

    computed: {
        text() {
            if (this.sentence) {
                return this.sentence;
            }
            if (this.subject && this.who) {
                return this.$tc('ldd-design.viewNote.missing', 0, { subject: this.subject, who: this.who });
            }
            if (this.action && this.who) {
                return this.$tc('ldd-design.viewNote.onlyAction', 0, { who: this.who, action: this.action });
            }
            const base = this.station
                ? this.$tc('ldd-design.viewNote.station', 0, { station: this.station })
                : this.$tc('ldd-design.viewNote.generic', 0);

            return this.who ? `${base} ${this.$tc('ldd-design.viewNote.who', 0, { who: this.who })}` : base;
        },
    },
};
