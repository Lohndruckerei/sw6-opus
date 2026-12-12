const s={template:`
<sw-modal class="lu-modal" :class="lddDesignClass" :title="$tc('ld-opus.shipping.move.title', 0, { label: group.label })" variant="default" @modal-close="$emit('close')">
    <p class="lu-finish__text">{{ $tc('ld-opus.shipping.move.text') }}</p>

    <fieldset class="lu-shipment-modal__jobs">
        <legend>{{ $tc('ld-opus.shipping.move.jobs') }} <sw-help-text :text="$tc('ld-opus.shipping.move.jobsHelp')" /></legend>
        <mt-checkbox
            v-for="job in movable"
            :key="job.jobId"
            :checked="jobIds.includes(job.jobId)"
            :label="job.jobNumber + ' · ' + job.lineItemLabel"
            :help-text="$tc('ld-opus.shipping.move.jobHelp')"
            :disabled="busy"
            @update:checked="toggle(job.jobId, $event)"
        />
    </fieldset>

    <mt-select
        v-model="target"
        :label="$tc('ld-opus.shipping.move.target')"
        :help-text="$tc('ld-opus.shipping.move.targetHelp')"
        :options="targetOptions"
        :disabled="busy"
        required
    />
    <p v-if="allSelected && target === NEW" class="ldd-muted lu-shipment-modal__hint">
        <mt-icon name="regular-info-circle" size="12px" /> {{ $tc('ld-opus.shipping.move.allToNew') }}
    </p>

    <mt-textarea
        v-model="note"
        :label="$tc('ld-opus.shipping.move.note')"
        :help-text="$tc('ld-opus.shipping.move.noteHelp')"
        :placeholder="$tc('ld-opus.shipping.move.notePlaceholder')"
        :maxlength="1000"
        :disabled="busy"
    />
    <p v-if="error" class="lu-form__error">{{ error }}</p>

    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="primary" size="small" :disabled="busy || !jobIds.length || !target" @click="submit">
            {{ $tc('ld-opus.shipping.move.button', jobIds.length, { n: jobIds.length }) }}
        </mt-button>
    </template>
</sw-modal>`,mixins:[Shopware.Mixin.getByName("ldd-design")],emits:["close","confirm"],props:{group:{type:Object,required:!0},groups:{type:Array,required:!0},busy:{type:Boolean,default:!1},error:{type:String,default:null}},data(){return{NEW:"new",jobIds:[],target:"new",note:""}},computed:{movable(){return this.group.jobs.filter(t=>t.jobStatus!=="cancelled")},allSelected(){return this.jobIds.length===this.movable.length},targetOptions(){const t=this.groups.filter(e=>e.id!==this.group.id&&e.status!=="done").map(e=>({value:e.id,label:this.$tc("ld-opus.shipping.move.targetGroup",0,{label:e.label,status:this.$tc(`ld-opus.shipping.status.${e.status}`,0,{arrived:e.arrived,total:e.total})})}));return[{value:this.NEW,label:this.$tc("ld-opus.shipping.move.targetNew")},...t]}},methods:{toggle(t,e){this.jobIds=e?[...new Set([...this.jobIds,t])]:this.jobIds.filter(l=>l!==t)},submit(){this.$emit("confirm",{jobIds:this.jobIds,toGroupId:this.target===this.NEW?null:this.target,note:this.note.trim()||null})}}};export{s as default};
