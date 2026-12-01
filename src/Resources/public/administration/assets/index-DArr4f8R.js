import{s,f as i}from"./setup-api-D6hHPlh5.js";import{a as o}from"./opus-api-CvDhzC_t.js";import"./ld-opus-BrsI17fI.js";const{Mixin:r}=Shopware,l=["regular-search","regular-file-export","regular-printer","regular-layer-group","regular-crop","regular-archive","regular-truck","regular-cog","regular-sliders-v","regular-view-grid"],d={template:`
<sw-modal :title="title" @modal-close="$emit('close')">
    <div class="lu-form">
        <mt-text-field v-model="form.name" :label="$tc('ld-opus.setup.stations.fieldName')" :help-text="$tc('ld-opus.setup.stations.helpName')"
            :error="err('name')" :disabled="!canAdmin" required />
        <mt-text-field v-model="form.shortName" :label="$tc('ld-opus.setup.stations.fieldShortName')" :help-text="$tc('ld-opus.setup.stations.helpShortName')"
            :error="err('shortName')" :disabled="!canAdmin" :maxlength="8" required />
        <mt-select v-model="form.color" :label="$tc('ld-opus.setup.stations.fieldColor')" :help-text="$tc('ld-opus.setup.stations.helpColor')"
            :options="colorOptions" :error="err('color')" :disabled="!canAdmin" />
        <mt-select v-model="form.icon" :label="$tc('ld-opus.setup.stations.fieldIcon')" :help-text="$tc('ld-opus.setup.stations.helpIcon')"
            :options="iconOptions" :error="err('icon')" :disabled="!canAdmin" />
        <mt-number-field v-model="form.capacity" number-type="int" :min="1" :label="$tc('ld-opus.setup.stations.fieldCapacity')"
            :help-text="$tc('ld-opus.setup.stations.helpCapacity')" :error="err('capacity')" :disabled="!canAdmin" />
        <mt-switch v-model="form.active" :label="$tc('ld-opus.setup.stations.fieldActive')" :help-text="$tc('ld-opus.setup.stations.helpActive')" :disabled="!canAdmin" />
        <mt-switch v-model="form.inDefaultRoute" :label="$tc('ld-opus.setup.stations.fieldDefaultRoute')" :help-text="$tc('ld-opus.setup.stations.helpDefaultRoute')" :disabled="!canAdmin" />
        <mt-switch v-model="form.dataCheck" :label="$tc('ld-opus.setup.stations.fieldDataCheck')" :help-text="$tc('ld-opus.setup.stations.helpDataCheck')"
            :error="err('dataCheck')" :disabled="!canAdmin" />
        <p v-if="err('dataCheck')" class="lu-form__error">{{ errors.dataCheck }}</p>
        <mt-banner v-if="isNew === false && station.active && !form.active" variant="attention">
            {{ $tc('ld-opus.setup.stations.deactivateHint') }}
        </mt-banner>
    </div>
    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc(canAdmin ? 'global.default.cancel' : 'ld-opus.setup.close') }}</mt-button>
        <mt-button v-if="canAdmin" variant="primary" size="small" :disabled="isSaving || !changed" @click="save">
            {{ $tc(isNew ? 'ld-opus.setup.stations.createButton' : 'ld-opus.setup.save') }}
        </mt-button>
    </template>
</sw-modal>`,mixins:[r.getByName("notification")],emits:["close","saved"],props:{station:{type:Object,required:!0},canAdmin:{type:Boolean,default:!1}},data(){const t=this.station;return{form:{name:t.name||"",shortName:t.shortName||"",color:t.color||"",icon:t.icon||"",capacity:t.capacity??null,active:t.active??!0,inDefaultRoute:t.inDefaultRoute??!0,dataCheck:t.dataCheck??!1},errors:{},isSaving:!1}},computed:{isNew(){return!this.station.id},title(){return this.isNew?this.$tc("ld-opus.setup.stations.create"):this.station.name},colorOptions(){return[{value:"",label:this.$tc("ld-opus.setup.stations.colorNone")},...["c1","c2","c3","c4"].map(t=>({value:t,label:this.$tc(`ld-opus.setup.stations.colors.${t}`)}))]},iconOptions(){return[{value:"",label:this.$tc("ld-opus.setup.stations.iconNone")},...l.map(t=>({value:t,label:t.replace("regular-","")}))]},payload(){const t=this.form;return{name:t.name.trim(),shortName:t.shortName.trim(),color:t.color||null,icon:t.icon||null,capacity:t.capacity?Number(t.capacity):null,active:t.active,inDefaultRoute:t.inDefaultRoute,dataCheck:t.dataCheck}},changes(){if(this.isNew)return this.payload;const t=this.station;return Object.fromEntries(Object.entries(this.payload).filter(([e,a])=>(t[e]??(e==="inDefaultRoute"?!0:e==="dataCheck"?!1:null))!==a))},changed(){return Object.keys(this.changes).length>0}},methods:{err(t){return this.errors[t]?{detail:this.errors[t]}:null},async save(){this.isSaving=!0,this.errors={};try{const t=this.isNew?await s.createStation(this.payload):await s.updateStation(this.station.id,this.changes);this.createNotificationSuccess({message:this.$tc("ld-opus.setup.stations.saved",0,{name:t.name})}),this.$emit("saved",t)}catch(t){const{status:e,detail:a}=o(t);e===422&&(this.errors=i(t)),this.createNotificationError({message:a||this.$tc("ld-opus.errors.action")})}finally{this.isSaving=!1}}}};export{d as default};
