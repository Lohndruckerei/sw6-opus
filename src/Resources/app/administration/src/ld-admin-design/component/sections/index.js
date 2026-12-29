/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/**
 * Rahmen der Zusatzinfos (ab 4.4, DESIGN.md 7.31): Überschrift „Weitere Angaben“ und die eingeklappten `ldd-section` darunter,
 * immer **unten** in der Akte bzw. am Eintrag. Die Reihenfolge der Abschnitte legt das Plugin im Template fest, nach `SECTION_KINDS`
 * (constants.js): Auftrag & Positionen · Zahlung · Versand · Rechnung · Notizen · eigene · Protokoll · Hilfe.
 *
 *   <ldd-sections>…<ldd-section kind="order" …/>…</ldd-sections>
 *
 * `title` ersetzt die Überschrift, `plain` lässt sie weg (z. B. in einer Listenzeile).
 */
export default {
    template: `
<div class="ldd-sections" :class="lddDesignClass" role="group" :aria-label="title || $tc('ldd-design.section.heading')">
    <h3 v-if="!plain" class="ldd-sections__heading">{{ title || $tc('ldd-design.section.heading') }}</h3>
    <slot />
</div>`,

    mixins: [Shopware.Mixin.getByName('ldd-design')],

    props: {
        title: { type: String, default: '' },
        plain: { type: Boolean, default: false },
    },
};
