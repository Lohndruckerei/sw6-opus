import setupApi from '../../service/setup-api';

/**
 * Einrichtung (Admin-API 0.2, KONZEPT 2): Stationen, Routing-Regeln, Simulator. Lesen mit ld_opus.viewer, Ändern mit
 * ld_opus.admin – ohne Recht sind die Knöpfe deaktiviert und sagen, warum (DESIGN.md Grundsatz 7).
 */
export default {
    template: `
<section class="lu-setup">
    <h1 class="lu-workspace__heading">
        <span class="lu-sicon"><mt-icon name="regular-cog" size="18px" /></span>
        {{ $tc('ld-opus.setup.title') }}
    </h1>

    <mt-banner v-if="isDemo" class="lu-workspace__demo" variant="attention" :title="$tc('ld-opus.workspace.demoTitle')">
        {{ $tc('ld-opus.setup.demoText') }}
    </mt-banner>

    <lu-tabs
        class="lu-setup__tabs"
        :items="tabItems"
        :active="tab"
        :aria-label="$tc('ld-opus.setup.title')"
        @select="selectTab"
    />

    <lu-station-admin v-if="tab === 'stationen'" :can-admin="canAdmin" @changed="$emit('stations-changed')" />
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
