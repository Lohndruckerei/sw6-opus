import{s as t}from"./setup-api-DMBnZpVO.js";import"./ld-opus-yla52T3j.js";import"./opus-api-C_ubobCY.js";const n={template:`
<section class="lu-setup">
    <h1 class="lu-workspace__heading">
        <span class="ldd-sicon"><mt-icon name="regular-cog" size="18px" /></span>
        {{ $tc('ld-opus.setup.title') }}
    </h1>

    <mt-banner v-if="isDemo" class="lu-workspace__demo" variant="attention" :title="$tc('ld-opus.workspace.demoTitle')">
        {{ $tc('ld-opus.setup.demoText') }}
    </mt-banner>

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
    <lu-assignment-list v-else-if="tab === 'mitarbeiter' && canPlan" />
    <mt-empty-state
        v-else-if="tab === 'mitarbeiter'"
        :headline="$tc('ld-opus.setup.assign.noPermissionTitle')"
        :description="$tc('ld-opus.setup.assign.noPermissionText')"
        icon="regular-lock"
    />
</section>`,inject:["acl"],emits:["stations-changed"],props:{tab:{type:String,required:!0},ruleId:{type:String,default:null}},data(){return{isDemo:!1}},computed:{canAdmin(){return this.acl.can("ld_opus.admin")},canPlan(){return this.acl.can("ld_opus.planner")},tabItems(){return[{name:"stationen",label:this.$tc("ld-opus.setup.tabs.stations"),icon:"regular-layer-group"},{name:"prozesse",label:this.$tc("ld-opus.setup.tabs.processes"),icon:"regular-list"},{name:"einstellungen",label:this.$tc("ld-opus.setup.tabs.settingTypes"),icon:"regular-sliders-v"},{name:"jobarten",label:this.$tc("ld-opus.setup.tabs.jobKinds"),icon:"regular-tag"},{name:"regeln",label:this.$tc("ld-opus.setup.tabs.rules"),icon:"regular-sliders-v"},{name:"simulator",label:this.$tc("ld-opus.setup.tabs.simulator"),icon:"regular-play"},...this.canPlan?[{name:"mitarbeiter",label:this.$tc("ld-opus.setup.tabs.assignments"),icon:"regular-users"}]:[]]}},async created(){this.isDemo=await t.isDemo()},methods:{selectTab(e){this.$router.push({name:"ld.opus.setup",params:{tab:e}})}}};export{n as default};
