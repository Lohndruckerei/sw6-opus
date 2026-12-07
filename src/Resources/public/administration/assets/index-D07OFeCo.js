import{a as i}from"./job-kinds-BldxZ_Am.js";import{f as l}from"./setup-api-DLRc6ulm.js";import{a as d}from"./opus-api-B6nvwNPL.js";import{b as c}from"./format-yz_fAD-I.js";import"./ld-opus-Bg_X8z5f.js";const{Mixin:m}=Shopware,r=["#2563eb","#7c3aed","#059669","#db2777","#0891b2","#65a30d"],j={template:`
<sw-modal :title="isNew ? $tc('ld-opus.setup.jobKinds.create') : jobKind.label" variant="default" @modal-close="$emit('close')">
    <div class="lu-form">
        <mt-text-field v-model="form.nameDe" :label="$tc('ld-opus.setup.jobKinds.fieldName')" :help-text="$tc('ld-opus.setup.jobKinds.helpName')"
            :error="err('name/de-DE') || err('name')" :disabled="!canAdmin" :maxlength="60" required @blur="suggestCode" />
        <mt-text-field v-model="form.nameEn" :label="$tc('ld-opus.setup.jobKinds.fieldNameEn')" :help-text="$tc('ld-opus.setup.jobKinds.helpNameEn')"
            :error="err('name/en-GB')" :disabled="!canAdmin" :maxlength="60" />
        <mt-text-field :model-value="form.code" :label="$tc('ld-opus.setup.jobKinds.fieldCode')" :help-text="$tc('ld-opus.setup.jobKinds.helpCode')"
            :error="err('code') || codeError" :disabled="!canAdmin || !isNew" :maxlength="6" required @update:model-value="form.code = upper($event)" />
        <mt-colorpicker v-model="form.color" :label="$tc('ld-opus.setup.jobKinds.fieldColor')" :help-text="$tc('ld-opus.setup.jobKinds.helpColor')"
            :error="err('color')" color-output="hex" :alpha="false" :disabled="!canAdmin" required />
        <mt-switch v-model="form.active" :label="$tc('ld-opus.setup.jobKinds.fieldActive')"
            :help-text="$tc(jobKind.code === 'REKLA' ? 'ld-opus.setup.jobKinds.helpActiveRekla' : 'ld-opus.setup.jobKinds.helpActive')"
            :disabled="!canAdmin || jobKind.code === 'REKLA'" />

        <p class="lu-muted">
            {{ $tc('ld-opus.setup.jobKinds.preview') }}
            <span class="lu-chip lu-kind-chip" :style="{ '--lu-t': color }">
                <mt-icon class="lu-chip__icon" name="regular-repeat" size="12px" />
                <span class="lu-chip__label">{{ form.nameDe.trim() || form.code || '–' }}</span>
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
</sw-modal>`,mixins:[m.getByName("notification")],emits:["close","saved"],props:{jobKind:{type:Object,required:!0},canAdmin:{type:Boolean,default:!1},count:{type:Number,default:0}},data(){var t,o;const e=this.jobKind;return{form:{code:e.code||"",nameDe:((t=e.name)==null?void 0:t["de-DE"])||"",nameEn:((o=e.name)==null?void 0:o["en-GB"])||"",color:e.color||r[this.count%r.length],active:e.active??!0},errors:{},isSaving:!1}},computed:{isNew(){return!this.jobKind.code},color(){return u(this.form.color)},codeError(){return!this.isNew||!this.form.code||/^[A-Z]{2,6}$/.test(this.form.code)?null:{detail:this.$tc("ld-opus.setup.jobKinds.codeInvalid")}},valid(){return!!this.form.nameDe.trim()&&/^[A-Z]{2,6}$/.test(this.form.code)&&!!this.color},payload(){const e=this.form,t={name:{"de-DE":e.nameDe.trim(),"en-GB":e.nameEn.trim()||null},color:this.color,active:this.jobKind.code==="REKLA"?!0:e.active};return this.isNew?{code:e.code,...t}:t},changes(){var o,s;if(this.isNew)return this.payload;const e=this.jobKind,t={name:{"de-DE":((o=e.name)==null?void 0:o["de-DE"])||"","en-GB":((s=e.name)==null?void 0:s["en-GB"])||null},color:e.color,active:e.active};return Object.fromEntries(Object.entries(this.payload).filter(([a,n])=>JSON.stringify(n)!==JSON.stringify(t[a])))},changed(){return Object.keys(this.changes).length>0},warnings(){const e=[];return this.isNew&&this.form.code&&e.push(this.$tc("ld-opus.setup.jobKinds.warnCodeFixed",0,{code:this.form.code})),!this.isNew&&this.jobKind.active&&!this.form.active&&e.push(this.$tc("ld-opus.setup.jobKinds.warnDeactivate",this.jobKind.jobCount||0,{n:this.jobKind.jobCount||0})),!this.isNew&&this.changes.color&&this.jobKind.jobCount&&e.push(this.$tc("ld-opus.setup.jobKinds.warnColor")),e}},methods:{err(e){return this.errors[e]?{detail:this.errors[e]}:null},upper(e){return String(e||"").toUpperCase().replace(/[^A-Z]/g,"").slice(0,6)},suggestCode(){this.isNew&&!this.form.code&&(this.form.code=this.upper(c(this.form.nameDe)))},async save(){this.isSaving=!0,this.errors={};try{const e=this.isNew?await i.create(this.payload):await i.update(this.jobKind.code,this.changes);this.createNotificationSuccess({message:this.$tc("ld-opus.setup.jobKinds.saved",0,{name:e.label})}),this.$emit("saved",e)}catch(e){const{status:t,detail:o}=d(e);t===422&&(this.errors=l(e)),this.createNotificationError({message:o||this.$tc("ld-opus.errors.action")})}finally{this.isSaving=!1}}}};function u(e){const t=String(e||"").trim().toLowerCase();if(/^#[0-9a-f]{6}$/.test(t))return t;if(/^#[0-9a-f]{3}$/.test(t))return`#${t.slice(1).split("").map(s=>s+s).join("")}`;const o=t.match(/^rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)/);return o?`#${o.slice(1,4).map(s=>Math.min(255,Number(s)).toString(16).padStart(2,"0")).join("")}`:null}export{j as default,u as normalizeColor};
