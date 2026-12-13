import{s as a,f as n}from"./setup-api-DMBnZpVO.js";import{apiError as l}from"./opus-api-C_ubobCY.js";import"./ld-opus-yla52T3j.js";const{Mixin:o}=Shopware,u={template:`
<sw-modal class="lu-modal" :class="lddDesignClass" :title="$tc('ld-opus.setup.assign.modalTitle', 0, { name: user.name })" @modal-close="$emit('close')">
    <mt-banner v-if="user.seesAll" variant="info">
        {{ $tc('ld-opus.setup.assign.seesAllHint') }}
    </mt-banner>
    <mt-banner v-if="!user.active" variant="info">
        {{ $tc('ld-opus.setup.assign.inactiveHint') }}
    </mt-banner>
    <mt-banner v-if="conflict" variant="attention" :title="$tc('ld-opus.setup.assign.conflictTitle')">
        {{ conflict }}
    </mt-banner>
    <p v-if="error" class="lu-form__error">{{ error }}</p>

    <p v-if="!stations.length" class="ldd-muted">{{ $tc('ld-opus.setup.assign.noStations') }}</p>
    <div v-else class="lu-assignment-modal__stations" role="group" :aria-label="$tc('ld-opus.setup.assign.columnStations')">
        <mt-checkbox
            v-for="station in stations"
            :key="station.id"
            :checked="selected.includes(station.id)"
            :label="station.active === false ? $tc('ld-opus.setup.assign.inactiveStation', 0, { name: station.name }) : station.name"
            :help-text="$tc('ld-opus.setup.assign.stationHelp', 0, { name: station.name })"
            @update:checked="toggle(station.id, $event)"
        />
    </div>
    <p v-if="!selected.length && stations.length && !user.seesAll" class="ldd-muted lu-assignment-modal__hint">
        {{ $tc('ld-opus.setup.assign.emptySelection') }}
    </p>

    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="primary" size="small" :disabled="isSaving || !changed" @click="save">
            {{ $tc('ld-opus.setup.save') }}
        </mt-button>
    </template>
</sw-modal>`,mixins:[o.getByName("notification"),Shopware.Mixin.getByName("ldd-design")],emits:["close","saved","reload"],props:{user:{type:Object,required:!0},stations:{type:Array,required:!0}},data(){return{selected:[...this.user.stationIds],expected:[...this.user.stationIds],isSaving:!1,conflict:null,error:null}},computed:{changed(){return[...this.selected].sort().join()!==[...this.expected].sort().join()}},methods:{toggle(e,s){this.selected=s?[...new Set([...this.selected,e])]:this.selected.filter(t=>t!==e)},async save(){this.isSaving=!0,this.error=null;try{const e=this.stations.map(t=>t.id).filter(t=>this.selected.includes(t)),s=await a.setUserStations(this.user.userId,e,this.expected);this.createNotificationSuccess({message:this.$tc("ld-opus.setup.assign.saved",0,{name:s.name})}),this.$emit("saved",s)}catch(e){const{status:s,detail:t,meta:i}=l(e);s===409&&(i!=null&&i.assignment)?(this.expected=[...i.assignment.stationIds],this.conflict=t||this.$tc("ld-opus.setup.assign.conflictText"),this.$emit("reload")):s===422?this.error=Object.values(n(e)).join(" ")||t:this.error=t||this.$tc("ld-opus.errors.action")}finally{this.isSaving=!1}}}};export{u as default};
