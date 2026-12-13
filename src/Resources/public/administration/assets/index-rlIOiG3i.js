import{a as n}from"./job-kinds-BjR_pEzW.js";import{f as c}from"./setup-api-DMBnZpVO.js";import{apiError as u}from"./opus-api-C_ubobCY.js";import{b as m}from"./format-BG42crvs.js";import{f as p}from"./constants-_LMzsqjQ.js";import"./ld-opus-yla52T3j.js";const{Mixin:a}=Shopware,i={c1:"#009fe3",c2:"#e5007e",c3:"#e0a800",c4:"#2b2b33"},g={template:`
<sw-modal class="lu-modal" :class="lddDesignClass" :title="isNew ? $tc('ld-opus.setup.jobKinds.create') : jobKind.label" variant="default" @modal-close="$emit('close')">
    <div class="lu-form">
        <mt-text-field v-model="form.nameDe" :label="$tc('ld-opus.setup.jobKinds.fieldName')" :help-text="$tc('ld-opus.setup.jobKinds.helpName')"
            :error="err('name/de-DE') || err('name')" :disabled="!canAdmin" :maxlength="60" required @blur="suggestCode" />
        <mt-text-field v-model="form.nameEn" :label="$tc('ld-opus.setup.jobKinds.fieldNameEn')" :help-text="$tc('ld-opus.setup.jobKinds.helpNameEn')"
            :error="err('name/en-GB')" :disabled="!canAdmin" :maxlength="60" />
        <mt-text-field :model-value="form.code" :label="$tc('ld-opus.setup.jobKinds.fieldCode')" :help-text="$tc('ld-opus.setup.jobKinds.helpCode')"
            :error="err('code') || codeError" :disabled="!canAdmin || !isNew" :maxlength="6" required @update:model-value="form.code = upper($event)" />
        <mt-select v-model="form.color" :label="$tc('ld-opus.setup.jobKinds.fieldColor')" :help-text="$tc('ld-opus.setup.jobKinds.helpColor')"
            :options="colorOptions" :error="err('color')" :disabled="!canAdmin" required />
        <mt-switch v-model="form.active" :label="$tc('ld-opus.setup.jobKinds.fieldActive')"
            :help-text="$tc(jobKind.code === 'REKLA' ? 'ld-opus.setup.jobKinds.helpActiveRekla' : 'ld-opus.setup.jobKinds.helpActive')"
            :disabled="!canAdmin || jobKind.code === 'REKLA'" />

        <p class="ldd-muted">
            {{ $tc('ld-opus.setup.jobKinds.preview') }}
            <span class="ldd-chip lu-kind-chip" :class="toneClass" :style="{ '--ldd-t': color }">
                <mt-icon class="ldd-chip__icon" name="regular-repeat" size="12px" />
                <span class="ldd-chip__label">{{ form.nameDe.trim() || form.code || $tc('ld-opus.setup.jobKinds.previewName') }}</span>
            </span>
            <code>{{ (form.code || 'ART') + '_270001 - 1' }}</code>
        </p>

        <mt-banner v-for="warning in warnings" :key="warning" variant="attention">{{ warning }}</mt-banner>
    </div>

    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc(canAdmin ? 'global.default.cancel' : 'ld-opus.setup.close') }}</mt-button>
        <mt-button v-if="canAdmin" variant="primary" size="small" :disabled="isSaving || !changed || !valid" @click="save">
            {{ $tc(isNew ? 'ld-opus.setup.jobKinds.createButton' : 'ld-opus.setup.save') }}
        </mt-button>
    </template>
</sw-modal>`,mixins:[a.getByName("notification"),a.getByName("ldd-design")],emits:["close","saved"],props:{jobKind:{type:Object,required:!0},canAdmin:{type:Boolean,default:!1},count:{type:Number,default:0}},data(){var t,s;const e=this.jobKind;return{form:{code:e.code||"",nameDe:((t=e.name)==null?void 0:t["de-DE"])||"",nameEn:((s=e.name)==null?void 0:s["en-GB"])||"",color:r(e.color)||Object.values(i)[this.count%4],active:e.active??!0},errors:{},isSaving:!1}},computed:{toneClass(){const e=p(this.color);return e?`is--${e}-color`:null},isNew(){return!this.jobKind.code},color(){return r(this.form.color)},colorOptions(){const e=Object.entries(i).map(([s,o])=>({value:o,label:this.$tc(`ld-opus.setup.stations.colors.${s}`)})),t=r(this.jobKind.color);return t&&!Object.values(i).includes(t)?[{value:t,label:this.$tc("ld-opus.setup.jobKinds.colorCurrent",0,{color:t})},...e]:e},codeError(){return!this.isNew||!this.form.code||/^[A-Z]{2,6}$/.test(this.form.code)?null:{detail:this.$tc("ld-opus.setup.jobKinds.codeInvalid")}},valid(){return!!this.form.nameDe.trim()&&/^[A-Z]{2,6}$/.test(this.form.code)&&!!this.color},payload(){const e=this.form,t={name:{"de-DE":e.nameDe.trim(),"en-GB":e.nameEn.trim()||null},color:this.color,active:this.jobKind.code==="REKLA"?!0:e.active};return this.isNew?{code:e.code,...t}:t},changes(){var s,o;if(this.isNew)return this.payload;const e=this.jobKind,t={name:{"de-DE":((s=e.name)==null?void 0:s["de-DE"])||"","en-GB":((o=e.name)==null?void 0:o["en-GB"])||null},color:e.color,active:e.active};return Object.fromEntries(Object.entries(this.payload).filter(([l,d])=>JSON.stringify(d)!==JSON.stringify(t[l])))},changed(){return Object.keys(this.changes).length>0},warnings(){const e=[];return this.isNew&&this.form.code&&e.push(this.$tc("ld-opus.setup.jobKinds.warnCodeFixed",0,{code:this.form.code})),!this.isNew&&this.jobKind.active&&!this.form.active&&e.push(this.$tc("ld-opus.setup.jobKinds.warnDeactivate",this.jobKind.jobCount||0,{n:this.jobKind.jobCount||0})),!this.isNew&&this.changes.color&&this.jobKind.jobCount&&e.push(this.$tc("ld-opus.setup.jobKinds.warnColor")),e}},methods:{err(e){return this.errors[e]?{detail:this.errors[e]}:null},upper(e){return String(e||"").toUpperCase().replace(/[^A-Z]/g,"").slice(0,6)},suggestCode(){this.isNew&&!this.form.code&&(this.form.code=this.upper(m(this.form.nameDe)))},async save(){this.isSaving=!0,this.errors={};try{const e=this.isNew?await n.create(this.payload):await n.update(this.jobKind.code,this.changes);this.createNotificationSuccess({message:this.$tc("ld-opus.setup.jobKinds.saved",0,{name:e.label})}),this.$emit("saved",e)}catch(e){const{status:t,detail:s}=u(e);t===422&&(this.errors=c(e)),this.createNotificationError({message:s||this.$tc("ld-opus.errors.action")})}finally{this.isSaving=!1}}}};function r(e){const t=String(e||"").trim().toLowerCase();if(/^#[0-9a-f]{6}$/.test(t))return t;if(/^#[0-9a-f]{3}$/.test(t))return`#${t.slice(1).split("").map(o=>o+o).join("")}`;const s=t.match(/^rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)/);return s?`#${s.slice(1,4).map(o=>Math.min(255,Number(o)).toString(16).padStart(2,"0")).join("")}`:null}export{i as KIND_COLORS,g as default,r as normalizeColor};
