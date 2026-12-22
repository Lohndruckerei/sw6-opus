import setupApi from '../../service/setup-api';

/**
 * Einrichtung (Admin-API 0.2, KONZEPT 2): Stationen, 0.7 Prozesse und Einstellungsarten, 0.14 Job-Arten, Routing-Regeln, Simulator. Lesen mit ld_opus.setup_view oder ld_opus.viewer, Ändern mit
 * ld_opus.admin – ohne Recht sind die Knöpfe deaktiviert und sagen, warum (DESIGN.md Grundsatz 7), oben steht die Hinweiszeile „nur ansehen“. Welcher
 * Mitarbeiter an welcher Maschine arbeitet, steht in den Ordo-Arbeitsplätzen (0.30).
 */
export default {
    template: `
<section class="lu-setup">
    <!-- U1: Überschrift steht im gemeinsamen Kopf des Rahmens (lu-workspace, heading) -->

    <mt-banner v-if="isDemo" class="lu-workspace__demo" variant="attention" :title="$tc('ld-opus.workspace.demoTitle')">
        {{ $tc('ld-opus.setup.demoText') }}
    </mt-banner>

    <!-- DESIGN.md 7.46 Punkt 4: ansehen ohne Pflege-Recht; der Probelauf ändert nichts und steht allen offen -->
    <ldd-view-note v-if="!canAdmin && tab !== 'simulator'" :who="$tc('ld-opus.setup.viewNoteWho')" />

    <ldd-tabs
        class="lu-setup__tabs"
        :items="tabItems"
        :active="tab"
        :aria-label="$tc('ld-opus.setup.title')"
        @select="selectTab"
    />

    <lu-station-admin v-if="tab === 'stationen'" :can-admin="canAdmin" @changed="$emit('stations-changed')" />
    <lu-process-list v-else-if="tab === 'prozesse'" :can-admin="canAdmin" @changed="$emit('stations-changed')" />
    <lu-setting-type-list v-else-if="tab === 'einstellungen'" :can-admin="canAdmin" />
    <lu-job-kind-list v-else-if="tab === 'jobarten'" :can-admin="canAdmin" />
    <lu-rule-editor v-else-if="tab === 'regeln' && ruleId" :rule-id="ruleId" :can-admin="canAdmin" />
    <lu-rule-list v-else-if="tab === 'regeln'" :can-admin="canAdmin" />
    <lu-simulator v-else-if="tab === 'simulator'" />
</section>`,

    inject: ['acl'],

    emits: ['stations-changed'],

    props: {
        tab: { type: String, required: true },
        ruleId: { type: String, default: null },
    },

    data() {
        return { isDemo: false };
    },

    computed: {
        canAdmin() {
            return this.acl.can('ld_opus.admin');
        },
        tabItems() {
            return [
                { name: 'stationen', label: this.$tc('ld-opus.setup.tabs.stations'), icon: 'regular-layer-group' },
                { name: 'prozesse', label: this.$tc('ld-opus.setup.tabs.processes'), icon: 'regular-list' },
                { name: 'einstellungen', label: this.$tc('ld-opus.setup.tabs.settingTypes'), icon: 'regular-sliders-v' },
                { name: 'jobarten', label: this.$tc('ld-opus.setup.tabs.jobKinds'), icon: 'regular-tag' },
                { name: 'regeln', label: this.$tc('ld-opus.setup.tabs.rules'), icon: 'regular-sliders-v' },
                { name: 'simulator', label: this.$tc('ld-opus.setup.tabs.simulator'), icon: 'regular-play' },
            ];
        },
    },

    async created() {
        this.isDemo = await setupApi.isDemo();
    },

    methods: {
        selectTab(name) {
            this.$router.push({ name: 'ld.opus.setup', params: { tab: name } });
        },
    },
};
