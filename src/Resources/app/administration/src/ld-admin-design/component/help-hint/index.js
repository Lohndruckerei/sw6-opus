/* GENERIERT aus ld-admin-design 4.19.0 (b60098d) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
import { helpMixin } from '../../help';

/**
 * „So geht’s“-Hinweis (DESIGN.md 7.21): erscheint nur im Hilfemodus (Benutzermenü des Arbeitsplatz-Rahmens), sonst nichts.
 * Kurze, nummerierte Schritte oder ein Satz, der die Station erklärt.
 *
 *   <ldd-help-hint title="So geht's"> 1. Position öffnen · 2. prüfen · 3. Weiterleiten </ldd-help-hint>
 */
export default {
    template: `
<aside v-if="lddHelpMode" class="ldd-help-hint" role="note">
    <mt-icon name="regular-lightbulb" size="16px" />
    <div class="ldd-help-hint__body">
        <b class="ldd-help-hint__title">{{ title || $tc('ldd-design.help.hintTitle') }}</b>
        <div class="ldd-help-hint__text"><slot /></div>
    </div>
</aside>`,

    mixins: [helpMixin],

    props: {
        title: { type: String, required: false, default: '' },
    },
};
