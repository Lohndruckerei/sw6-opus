import{s as r,f as p}from"./setup-api-DF4khM0n.js";import"./opus-api-Ct1tFSGZ.js";import{k as u}from"./ld-opus-jdyCx1Dr.js";const{Mixin:d}=Shopware,c=["regular-search","regular-file-export","regular-printer","regular-layer-group","regular-crop","regular-archive","regular-truck","regular-cog","regular-sliders-v","regular-view-grid"],o=t=>JSON.parse(JSON.stringify(t??null)),m=/^[a-z0-9][a-z0-9_.-]{0,63}$/,y={template:`
<sw-modal class="lu-modal" :class="lddDesignClass" :title="title" variant="large" @modal-close="$emit('close')">
    <ldd-tabs class="lu-station-modal__tabs" :items="tabItems" :active="tab" :aria-label="title" @select="tab = $event" />

    <div v-show="tab === 'general'" class="lu-form lu-form--grid">
        <mt-text-field v-model="form.name" :label="$tc('ld-opus.setup.stations.fieldName')" :help-text="$tc('ld-opus.setup.stations.helpName')"
            :error="err('name')" :disabled="!canAdmin" required />
        <mt-text-field v-model="form.shortName" :label="$tc('ld-opus.setup.stations.fieldShortName')" :help-text="$tc('ld-opus.setup.stations.helpShortName')"
            :error="err('shortName')" :disabled="!canAdmin" :maxlength="8" required />
        <mt-select v-if="processes.length" v-model="form.processId" :label="$tc('ld-opus.setup.stations.fieldProcess')"
            :help-text="$tc('ld-opus.setup.stations.helpProcess')" :options="processOptions" :error="err('processId')" :disabled="!canAdmin" />
        <mt-number-field v-model="form.capacity" number-type="int" :min="1" :label="$tc('ld-opus.setup.stations.fieldCapacity')"
            :help-text="$tc('ld-opus.setup.stations.helpCapacity')" :error="err('capacity')" :disabled="!canAdmin" />
        <mt-select v-model="form.color" :label="$tc('ld-opus.setup.stations.fieldColor')" :help-text="$tc('ld-opus.setup.stations.helpColor')"
            :options="colorOptions" :error="err('color')" :disabled="!canAdmin" />
        <mt-select v-model="form.icon" :label="$tc('ld-opus.setup.stations.fieldIcon')" :help-text="$tc('ld-opus.setup.stations.helpIcon')"
            :options="iconOptions" :error="err('icon')" :disabled="!canAdmin" />
        <mt-switch v-model="form.active" :label="$tc('ld-opus.setup.stations.fieldActive')" :help-text="$tc('ld-opus.setup.stations.helpActive')" :disabled="!canAdmin" />
        <mt-switch v-if="!processes.length" v-model="form.inDefaultRoute" :label="$tc('ld-opus.setup.stations.fieldDefaultRoute')"
            :help-text="$tc('ld-opus.setup.stations.helpDefaultRoute')" :disabled="!canAdmin" />
        <mt-switch v-model="form.dataCheck" :label="$tc('ld-opus.setup.stations.fieldDataCheck')" :help-text="$tc('ld-opus.setup.stations.helpDataCheck')"
            :error="err('dataCheck')" :disabled="!canAdmin" />
        <mt-switch v-model="form.shipping" :label="$tc('ld-opus.setup.stations.fieldShipping')" :help-text="$tc('ld-opus.setup.stations.helpShipping')"
            :error="err('shipping')" :disabled="!canAdmin" />
        <mt-switch v-model="form.gangs" :label="$tc('ld-opus.setup.stations.fieldGangs')"
            :help-text="$tc(form.shipping ? 'ld-opus.setup.stations.helpGangsShipping' : 'ld-opus.setup.stations.helpGangs')"
            :error="err('gangs')" :disabled="!canAdmin || form.shipping" />

        <fieldset class="lu-station-modal__marks">
            <legend>
                {{ $tc('ld-opus.setup.stations.marksTitle') }}
                <sw-help-text :text="$tc('ld-opus.setup.stations.helpMarks')" />
            </legend>
            <mt-text-field v-model="form.startKey" :label="$tc('ld-opus.setup.stations.fieldStartKey')" :help-text="$tc('ld-opus.setup.stations.helpStartKey')"
                :error="err('statusOnStart/key') || err('statusOnStart')" :disabled="!canAdmin" :maxlength="64" />
            <mt-text-field v-model="form.startLabel" :label="$tc('ld-opus.setup.stations.fieldStartLabel')" :help-text="$tc('ld-opus.setup.stations.helpStartLabel')"
                :error="err('statusOnStart/label')" :disabled="!canAdmin" :maxlength="255" />
            <mt-text-field v-model="form.finishKey" :label="$tc('ld-opus.setup.stations.fieldFinishKey')" :help-text="$tc('ld-opus.setup.stations.helpFinishKey')"
                :error="err('statusOnFinish/key') || err('statusOnFinish')" :disabled="!canAdmin" :maxlength="64" />
            <mt-text-field v-model="form.finishLabel" :label="$tc('ld-opus.setup.stations.fieldFinishLabel')" :help-text="$tc('ld-opus.setup.stations.helpFinishLabel')"
                :error="err('statusOnFinish/label')" :disabled="!canAdmin" :maxlength="255" />
        </fieldset>
    </div>

    <div v-show="tab === 'capabilities'" class="lu-station-modal__settings">
        <p class="ldd-muted">{{ $tc('ld-opus.setup.stations.capabilitiesIntro') }}</p>
        <p v-if="!types.length" class="ldd-muted">{{ $tc('ld-opus.setup.stations.noSettingTypes') }}</p>
        <table v-else class="lu-setup__table">
            <thead>
                <tr>
                    <th>{{ $tc('ld-opus.setup.settingTypes.columnName') }}</th>
                    <th>{{ $tc('ld-opus.setup.stations.columnCapability') }} <sw-help-text :text="$tc('ld-opus.setup.stations.helpCapability')" /></th>
                    <th>{{ $tc('ld-opus.setup.stations.columnDefault') }} <sw-help-text :text="$tc('ld-opus.setup.stations.helpDefault')" /></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="type in types" :key="type.key" :class="{ 'is--inactive': !type.active }">
                    <td>
                        <strong>{{ type.label }}</strong>
                        <sw-help-text v-if="type.helpText" :text="type.helpText" />
                        <small class="ldd-muted lu-station-modal__key">{{ type.key }}</small>
                    </td>
                    <td>
                        <div v-if="type.kind === 'select'" class="lu-station-modal__values">
                            <mt-checkbox
                                v-for="option in visibleOptions(type, capabilityValues(type))"
                                :key="option.key"
                                :checked="capabilityValues(type).includes(option.key)"
                                :label="option.label"
                                :help-text="$tc('ld-opus.setup.stations.helpCapabilityValue', 0, { value: option.label, station: form.name || '…' })"
                                :disabled="!canAdmin"
                                @update:checked="toggleValue(type, option.key, $event)"
                            />
                        </div>
                        <div v-else-if="type.kind === 'number'" class="lu-station-modal__range">
                            <mt-number-field :model-value="capability(type).min ?? null" number-type="float" :label="$tc('ld-opus.setup.stations.min')"
                                :help-text="$tc('ld-opus.setup.stations.helpMin', 0, { name: type.label })" :disabled="!canAdmin" @update:model-value="setRange(type, 'min', $event)" />
                            <mt-number-field :model-value="capability(type).max ?? null" number-type="float" :label="$tc('ld-opus.setup.stations.max')"
                                :help-text="$tc('ld-opus.setup.stations.helpMax', 0, { name: type.label })" :disabled="!canAdmin" @update:model-value="setRange(type, 'max', $event)" />
                        </div>
                        <mt-select v-else-if="type.kind === 'bool'" :model-value="boolCapability(type)" :label="$tc('ld-opus.setup.stations.columnCapability')"
                            :help-text="$tc('ld-opus.setup.stations.helpBool', 0, { name: type.label })" :options="boolOptions" :disabled="!canAdmin"
                            @update:model-value="setBool(type, $event)" />
                        <span v-else class="ldd-muted">{{ $tc('ld-opus.setup.stations.textNoCapability') }}</span>
                        <p v-if="err('capabilities/' + type.key)" class="lu-form__error">{{ errors['capabilities/' + type.key] }}</p>
                    </td>
                    <td>
                        <lu-setting-value
                            :setting-type="type"
                            :model-value="form.defaults[type.key] ?? null"
                            :label="$tc('ld-opus.setup.stations.columnDefault')"
                            :help-text="$tc('ld-opus.setup.stations.helpDefaultValue', 0, { name: type.label })"
                            :error="err('defaults/' + type.key)"
                            :disabled="!canAdmin"
                            @update:model-value="setDefault(type, $event)"
                        />
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

    <div v-show="tab === 'presets'" class="lu-station-modal__presets">
        <p class="ldd-muted">{{ $tc('ld-opus.setup.stations.presetsIntro') }}</p>
        <mt-card
            v-for="(preset, index) in form.presets"
            :key="preset.uid"
            :title="preset.name || $tc('ld-opus.setup.stations.presetNew')"
            :position-identifier="'lu-station-preset-' + index"
        >
            <div class="lu-form lu-form--grid">
                <mt-text-field v-model="preset.name" :label="$tc('ld-opus.setup.stations.presetName')" :help-text="$tc('ld-opus.setup.stations.helpPresetName')"
                    :error="err('presets/' + index + '/name')" :disabled="!canAdmin" :maxlength="255" required />
                <lu-setting-value
                    v-for="type in types"
                    :key="type.key"
                    :setting-type="type"
                    :model-value="preset.settings[type.key] ?? null"
                    :label="type.label"
                    :help-text="type.helpText || $tc('ld-opus.setup.stations.helpPresetValue', 0, { name: type.label })"
                    :error="err('presets/' + index + '/settings/' + type.key)"
                    :disabled="!canAdmin"
                    @update:model-value="setPresetValue(preset, type, $event)"
                />
            </div>
            <mt-button v-if="canAdmin" variant="secondary" size="small" @click="form.presets.splice(index, 1)">
                <mt-icon name="regular-trash" size="14px" /> {{ $tc('ld-opus.setup.stations.presetRemove') }}
            </mt-button>
        </mt-card>
        <p v-if="!form.presets.length" class="ldd-muted">{{ $tc('ld-opus.setup.stations.presetsEmpty') }}</p>
        <mt-button v-if="canAdmin" variant="secondary" size="small" :disabled="!types.length" @click="addPreset">
            <mt-icon name="regular-plus-circle" size="14px" /> {{ $tc('ld-opus.setup.stations.presetAdd') }}
        </mt-button>
    </div>

    <div class="lu-station-modal__warnings">
        <mt-banner v-for="warning in warnings" :key="warning" variant="attention">{{ warning }}</mt-banner>
    </div>

    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc(canAdmin ? 'global.default.cancel' : 'ld-opus.setup.close') }}</mt-button>
        <mt-button v-if="canAdmin" variant="primary" size="small" :disabled="isSaving || !changed" @click="save">
            {{ $tc(isNew ? 'ld-opus.setup.stations.createButton' : 'ld-opus.setup.save') }}
        </mt-button>
    </template>
</sw-modal>`,mixins:[d.getByName("notification"),Shopware.Mixin.getByName("ldd-design")],emits:["close","saved"],props:{station:{type:Object,required:!0},canAdmin:{type:Boolean,default:!1},processes:{type:Array,default:()=>[]},settingTypes:{type:Array,default:()=>[]}},data(){var s,a,n,i;const t=this.station;let e=0;return{tab:"general",form:{name:t.name||"",shortName:t.shortName||"",color:t.color||"",icon:t.icon||"",capacity:t.capacity??null,active:t.active??!0,inDefaultRoute:t.inDefaultRoute??!0,dataCheck:t.dataCheck??!1,shipping:t.shipping??!1,gangs:t.gangs??!1,processId:t.processId||"",startKey:((s=t.statusOnStart)==null?void 0:s.key)||"",startLabel:((a=t.statusOnStart)==null?void 0:a.label)||"",finishKey:((n=t.statusOnFinish)==null?void 0:n.key)||"",finishLabel:((i=t.statusOnFinish)==null?void 0:i.label)||"",capabilities:o(t.capabilities||{}),defaults:o(t.defaults||{}),presets:(t.presets||[]).map(l=>({uid:e+=1,id:l.id,name:l.name,settings:o(l.settings||{})}))},nextUid:e+1,errors:{},isSaving:!1}},computed:{isNew(){return!this.station.id},title(){return this.isNew?this.$tc("ld-opus.setup.stations.create"):this.station.name},types(){const t=new Set([...Object.keys(this.form.capabilities),...Object.keys(this.form.defaults),...this.form.presets.flatMap(e=>Object.keys(e.settings))]);return this.settingTypes.filter(e=>e.active||t.has(e.key))},tabItems(){const t=e=>Object.keys(this.errors).some(s=>s.startsWith(e));return[{name:"general",label:this.$tc("ld-opus.setup.stations.tabGeneral"),icon:"regular-cog",warn:Object.keys(this.errors).some(e=>!e.startsWith("capabilities")&&!e.startsWith("defaults")&&!e.startsWith("presets")),warnText:this.$tc("ld-opus.setup.stations.tabError")},{name:"capabilities",label:this.$tc("ld-opus.setup.stations.tabCapabilities"),icon:"regular-sliders-v",count:Object.keys(this.form.capabilities).length||null,warn:t("capabilities")||t("defaults"),warnText:this.$tc("ld-opus.setup.stations.tabError")},{name:"presets",label:this.$tc("ld-opus.setup.stations.tabPresets"),icon:"regular-layer-group",count:this.form.presets.length||null,warn:t("presets"),warnText:this.$tc("ld-opus.setup.stations.tabError")}]},processOptions(){return[...this.isNew?[{value:"",label:this.$tc("ld-opus.setup.stations.processOwn")}]:[],...this.processes.map(e=>({value:e.id,label:`${e.label} · ${this.$tc(`ld-opus.setup.processes.modes.${e.mode}`)}${e.active?"":` – ${this.$tc("ld-opus.setup.inactive")}`}`}))]},colorOptions(){return[{value:"",label:this.$tc("ld-opus.setup.stations.colorNone")},...["c1","c2","c3","c4"].map(t=>({value:t,label:this.$tc(`ld-opus.setup.stations.colors.${t}`)}))]},iconOptions(){return[{value:"",label:this.$tc("ld-opus.setup.stations.iconNone")},...c.map(t=>({value:t,label:t.replace("regular-","")}))]},boolOptions(){return[{value:"",label:this.$tc("ld-opus.setup.stations.boolAny")},{value:"yes",label:this.$tc("ld-opus.setup.stations.boolYes")},{value:"no",label:this.$tc("ld-opus.setup.stations.boolNo")}]},payload(){const t=this.form,e=(a,n)=>a.trim()||n.trim()?{key:a.trim(),label:n.trim()}:null,s={name:t.name.trim(),shortName:t.shortName.trim(),color:t.color||null,icon:t.icon||null,capacity:t.capacity?Number(t.capacity):null,active:t.active,dataCheck:t.dataCheck,shipping:t.shipping,gangs:t.gangs&&!t.shipping,statusOnStart:e(t.startKey,t.startLabel),statusOnFinish:e(t.finishKey,t.finishLabel)};return this.processes.length?(t.processId&&(s.processId=t.processId),s.capabilities=o(t.capabilities),s.defaults=o(t.defaults),s.presets=t.presets.map(a=>({id:a.id||null,name:a.name.trim(),settings:o(a.settings)}))):s.inDefaultRoute=t.inDefaultRoute,s},changes(){if(this.isNew)return this.payload;const t=this.station,e={name:t.name,shortName:t.shortName,color:t.color??null,icon:t.icon??null,capacity:t.capacity??null,active:t.active,dataCheck:t.dataCheck??!1,shipping:t.shipping??!1,gangs:t.gangs??!1,inDefaultRoute:t.inDefaultRoute??!0,statusOnStart:t.statusOnStart??null,statusOnFinish:t.statusOnFinish??null,processId:t.processId,capabilities:t.capabilities||{},defaults:t.defaults||{},presets:(t.presets||[]).map(a=>({id:a.id,name:a.name,settings:a.settings||{}}))},s=(a,n)=>JSON.stringify(a)===JSON.stringify(n);return Object.fromEntries(Object.entries(this.payload).filter(([a,n])=>!s(n,e[a])))},changed(){return Object.keys(this.changes).length>0},warnings(){const t=[],e=this.form,s=this.station;!this.isNew&&s.active&&!e.active&&t.push(this.$tc("ld-opus.setup.stations.deactivateHint"));const a=(i,l)=>(i.trim()||l.trim())&&(!i.trim()||!l.trim());if((a(e.startKey,e.startLabel)||a(e.finishKey,e.finishLabel))&&t.push(this.$tc("ld-opus.setup.stations.warnMarkIncomplete")),[e.startKey,e.finishKey].some(i=>i.trim()&&!m.test(i.trim()))&&t.push(this.$tc("ld-opus.setup.stations.warnMarkKey")),!this.isNew&&this.processes.length&&s.processId&&e.processId!==s.processId){const i=this.processes.find(l=>l.id===s.processId);t.push(this.$tc((i==null?void 0:i.defaultStationId)===s.id?"ld-opus.setup.stations.warnMoveDefault":"ld-opus.setup.stations.warnMove",0,{process:(i==null?void 0:i.label)||"–"}))}e.presets.some(i=>!i.name.trim())&&t.push(this.$tc("ld-opus.setup.stations.warnPresetName")),e.presets.some(i=>!Object.keys(i.settings).length)&&t.push(this.$tc("ld-opus.setup.stations.warnPresetEmpty"));const n=this.types.filter(i=>{var l;return i.kind==="select"&&e.defaults[i.key]&&((l=e.capabilities[i.key])==null?void 0:l.values)&&!e.capabilities[i.key].values.includes(e.defaults[i.key])});return n.length&&t.push(this.$tc("ld-opus.setup.stations.warnDefaultCapability",0,{names:n.map(i=>i.label).join(", ")})),t}},methods:{err(t){return this.errors[t]?{detail:this.errors[t]}:null},capability(t){return this.form.capabilities[t.key]||{}},capabilityValues(t){return this.capability(t).values||[]},visibleOptions(t,e){return(t.options||[]).filter(s=>s.active!==!1||e.includes(s.key))},toggleValue(t,e,s){const a=this.capabilityValues(t),n=s?[...new Set([...a,e])]:a.filter(l=>l!==e),i=(t.options||[]).map(l=>l.key).filter(l=>n.includes(l));this.setCapability(t,i.length?{values:i}:null)},setRange(t,e,s){const a={...this.capability(t)};s===null||s===""||Number.isNaN(Number(s))?delete a[e]:a[e]=Number(s),this.setCapability(t,Object.keys(a).length?a:null)},boolCapability(t){const e=this.form.capabilities[t.key];return e?e.supported?"yes":"no":""},setBool(t,e){this.setCapability(t,e?{supported:e==="yes"}:null)},setCapability(t,e){const s={...this.form.capabilities};e?s[t.key]=e:delete s[t.key],this.form.capabilities=s},setDefault(t,e){const s={...this.form.defaults};e===null?delete s[t.key]:s[t.key]=e,this.form.defaults=s},setPresetValue(t,e,s){const a={...t.settings};s===null?delete a[e.key]:a[e.key]=s,t.settings=a},addPreset(){this.form.presets.push({uid:this.nextUid,id:null,name:"",settings:o(this.form.defaults)}),this.nextUid+=1},async save(){this.isSaving=!0,this.errors={};try{const t=this.isNew?await r.createStation(this.payload):await r.updateStation(this.station.id,this.changes);this.createNotificationSuccess({message:this.$tc("ld-opus.setup.stations.saved",0,{name:t.name})}),this.$emit("saved",t)}catch(t){const{status:e,detail:s}=u(t);if(e===422){this.errors=p(t);const a=Object.keys(this.errors)[0]||"";/^(capabilities|defaults)/.test(a)?this.tab="capabilities":a.startsWith("presets")?this.tab="presets":a&&(this.tab="general")}this.createNotificationError({message:s||this.$tc("ld-opus.errors.action")})}finally{this.isSaving=!1}}}};export{y as default};
