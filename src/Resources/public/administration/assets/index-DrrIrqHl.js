import s,{apiError as i}from"./opus-api-Dzb22iz2.js";import"./ld-opus-BXQH1T_5.js";const{Mixin:d}=Shopware,u={template:`
<sw-modal class="lu-modal lu-gang-modal" :class="lddDesignClass" :title="$tc('ld-opus.gang.create.title', 0, { station: stationName })" variant="large" @modal-close="$emit('close')">
    <mt-banner variant="info" icon="regular-lightbulb">{{ $tc('ld-opus.gang.create.info') }}</mt-banner>
    <sw-loader v-if="loading" size="32px" />
    <p v-if="error" class="lu-gang-modal__error" role="alert">{{ error }}</p>

    <template v-if="!loading && candidates">
        <mt-empty-state
            v-if="!candidates.suggestions.length && !addable.length"
            :headline="$tc('ld-opus.gang.create.emptyTitle')"
            :description="$tc('ld-opus.gang.create.emptyText')"
            icon="regular-layer-group"
        />

        <section v-for="group in candidates.suggestions" :key="group.key" class="lu-gang-modal__group">
            <h3 class="lu-gang-modal__head">
                <mt-icon name="regular-layer-group" size="16px" />
                {{ $tc('ld-opus.gang.create.groupTitle', 0, { order: group.order.orderNumber || '–' }) }}
            </h3>
            <p class="ldd-muted">
                {{ $tc('ld-opus.gang.material') }}: {{ group.material ? group.material.label : $tc('ld-opus.gang.unknown') }} ·
                {{ $tc('ld-opus.gang.laminate') }}: {{ group.laminate ? group.laminate.label : $tc('ld-opus.gang.unknown') }}
                <template v-if="group.areaSqm !== null"> · {{ area(group.areaSqm) }}</template>
            </p>
            <ul class="lu-gang-modal__jobs">
                <li v-for="job in group.jobs" :key="job.jobId">
                    <mt-checkbox
                        :checked="isChecked(group.key, job.jobId)"
                        :label="job.jobNumber + ' – ' + job.lineItem.label"
                        :help-text="$tc('ld-opus.gang.create.jobHelp')"
                        @update:checked="toggle(group.key, job.jobId, $event)"
                    />
                    <span class="ldd-muted">{{ job.lineItem.quantity }} {{ $tc('ld-opus.gang.pieces') }}<template v-if="job.areaSqm !== null"> · {{ area(job.areaSqm) }}</template></span>
                </li>
            </ul>
            <mt-button
                variant="primary"
                size="small"
                :disabled="busy || selectedCount(group.key) < 2"
                @click="create(group)"
            >
                <mt-icon name="regular-layer-group" size="14px" />
                {{ $tc('ld-opus.gang.create.button', selectedCount(group.key), { n: selectedCount(group.key) }) }}
            </mt-button>
        </section>

        <section v-for="entry in addable" :key="entry.gang.id" class="lu-gang-modal__group">
            <h3 class="lu-gang-modal__head">
                <mt-icon name="regular-plus-circle" size="16px" />
                {{ $tc('ld-opus.gang.create.addTitle', 0, { number: entry.gang.number }) }}
            </h3>
            <ul class="lu-gang-modal__jobs">
                <li v-for="job in entry.jobs" :key="job.jobId">
                    <mt-checkbox
                        :checked="isChecked(entry.gang.id, job.jobId)"
                        :label="job.jobNumber + ' – ' + job.lineItem.label"
                        :help-text="$tc('ld-opus.gang.create.addHelp')"
                        @update:checked="toggle(entry.gang.id, job.jobId, $event)"
                    />
                </li>
            </ul>
            <mt-button variant="secondary" size="small" :disabled="busy || selectedCount(entry.gang.id) < 1" @click="add(entry)">
                {{ $tc('ld-opus.gang.create.addButton', selectedCount(entry.gang.id), { n: selectedCount(entry.gang.id), number: entry.gang.number }) }}
            </mt-button>
        </section>

        <mt-textarea
            v-if="candidates.suggestions.length"
            v-model="note"
            :label="$tc('ld-opus.gang.create.noteLabel')"
            :help-text="$tc('ld-opus.gang.create.noteHelp')"
            :placeholder="$tc('ld-opus.gang.create.notePlaceholder')"
            :maxlength="1000"
        />
    </template>

    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.close') }}</mt-button>
    </template>
</sw-modal>`,mixins:[Shopware.Mixin.getByName("ldd-design"),d.getByName("notification")],emits:["close","changed"],props:{stationId:{type:String,required:!0},stationName:{type:String,required:!0}},data(){return{loading:!0,busy:!1,error:null,candidates:null,selected:{},note:""}},computed:{addable(){if(!this.candidates)return[];const e=new Map;return[...this.candidates.suggestions.flatMap(t=>t.jobs),...this.candidates.single].forEach(t=>e.set(t.jobId,t)),this.candidates.openGangs.map(t=>({...t,jobs:t.addableJobIds.map(a=>e.get(a)).filter(Boolean)})).filter(t=>t.jobs.length)}},created(){this.load()},methods:{async load(){this.loading=!0,this.error=null;try{this.candidates=await s.gangCandidates(this.stationId);const e={};this.candidates.suggestions.forEach(t=>{e[t.key]=t.jobs.map(a=>a.jobId)}),this.selected=e}catch(e){this.error=i(e).detail||this.$tc("ld-opus.gang.error")}finally{this.loading=!1}},isChecked(e,t){return(this.selected[e]||[]).includes(t)},toggle(e,t,a){const l=(this.selected[e]||[]).filter(n=>n!==t);this.selected={...this.selected,[e]:a?[...l,t]:l}},selectedCount(e){return(this.selected[e]||[]).length},area(e){var t;return`${Number(e).toLocaleString(((t=this.$i18n)==null?void 0:t.locale)||"de-DE",{maximumFractionDigits:2})} m²`},async create(e){await this.run(()=>s.gangCreate({stationId:this.stationId,jobIds:this.selected[e.key],note:this.note.trim()||null}))},async add(e){await this.run(()=>s.gangAction(e.gang.id,"jobs",{jobIds:this.selected[e.gang.id]},e.gang.revision))},async run(e){var t,a;this.busy=!0,this.error=null;try{const{gang:l,warnings:n}=await e();this.createNotificationSuccess({message:this.$tc("ld-opus.gang.create.done",0,{number:l.number,n:l.members.filter(o=>!o.leftAt).length})}),(n||[]).forEach(o=>this.createNotificationWarning({message:o})),this.$emit("changed",l)}catch(l){const n=i(l),o=((a=(t=n.meta)==null?void 0:t.errors)==null?void 0:a.map(r=>r.message))||[];this.error=o.length?o.join(" "):n.detail||this.$tc("ld-opus.gang.error"),await this.load()}finally{this.busy=!1}}}};export{u as default};
