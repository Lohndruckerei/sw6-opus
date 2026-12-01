import{s as t}from"./setup-api-B-ldG6td.js";import"./ld-opus-MkTkf0XD.js";import"./opus-api-DKdVgq0a.js";const i={template:`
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
</section>`,inject:["acl"],emits:["stations-changed"],props:{tab:{type:String,required:!0},ruleId:{type:String,default:null}},data(){return{isDemo:!1}},computed:{canAdmin(){return this.acl.can("ld_opus.admin")},tabItems(){return[{name:"stationen",label:this.$tc("ld-opus.setup.tabs.stations"),icon:"regular-layer-group"},{name:"regeln",label:this.$tc("ld-opus.setup.tabs.rules"),icon:"regular-sliders-v"},{name:"simulator",label:this.$tc("ld-opus.setup.tabs.simulator"),icon:"regular-play"}]}},async created(){this.isDemo=await t.isDemo()},methods:{selectTab(e){this.$router.push({name:"ld.opus.setup",params:{tab:e}})}}};export{i as default};
