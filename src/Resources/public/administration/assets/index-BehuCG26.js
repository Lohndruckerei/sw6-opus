import s from"./opus-api-B0PAh9WQ.js";import{b as d}from"./format-CI0EC6MI.js";import{k as r}from"./ld-opus-DzQ-9vw-.js";const{Mixin:g}=Shopware,p={template:`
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
                <template v-if="group.orders && group.orders.length > 1">
                    {{ $tc('ld-opus.gang.create.groupTitleOrders', 0, { orders: orderList(group.orders) }) }}
                </template>
                <template v-else>
                    {{ $tc('ld-opus.gang.create.groupTitle', 0, { order: group.order.orderNumber || '–' }) }}
                </template>
            </h3>
            <mt-banner v-if="dueSpread(group.jobs)" variant="attention" class="lu-gang-modal__due">
                {{ $tc('ld-opus.gang.create.dueSpread', 0, { from: formatDay(dueSpread(group.jobs).from), to: formatDay(dueSpread(group.jobs).to) }) }}
            </mt-banner>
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
                    <span class="ldd-muted">{{ job.lineItem.quantity }} {{ $tc('ld-opus.gang.pieces') }}<template v-if="job.areaSqm !== null"> · {{ area(job.areaSqm) }}</template><template v-if="job.dueDate"> · {{ $tc('ld-opus.gang.create.due', 0, { date: formatDay(job.dueDate) }) }}</template></span>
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

        <section v-if="candidates.single.length" class="lu-gang-modal__group lu-gang-modal__single">
            <h3 class="lu-gang-modal__head">
                <mt-icon name="regular-ban" size="16px" />
                {{ $tc('ld-opus.gang.create.singleTitle', candidates.single.length, { n: candidates.single.length }) }}
            </h3>
            <p class="ldd-muted">{{ $tc('ld-opus.gang.create.singleHelp') }}</p>
            <ul class="lu-gang-modal__jobs">
                <li v-for="job in candidates.single" :key="job.jobId">
                    <span>
                        <strong>{{ job.jobNumber }}</strong> – {{ job.lineItem.label }}
                        <span class="ldd-muted">
                            · {{ $tc('ld-opus.gang.material') }}: {{ job.material ? job.material.label : $tc('ld-opus.gang.unknown') }}
                            · {{ $tc('ld-opus.gang.laminate') }}: {{ job.laminate ? job.laminate.label : $tc('ld-opus.gang.unknown') }}
                        </span>
                    </span>
                    <span class="ldd-muted">{{ singleReason(job) }}</span>
                </li>
            </ul>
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
</sw-modal>`,mixins:[Shopware.Mixin.getByName("ldd-design"),g.getByName("notification")],emits:["close","changed"],props:{stationId:{type:String,required:!0},stationName:{type:String,required:!0}},data(){return{loading:!0,busy:!1,error:null,candidates:null,selected:{},note:""}},computed:{addable(){if(!this.candidates)return[];const t=new Map;return[...this.candidates.suggestions.flatMap(e=>e.jobs),...this.candidates.single].forEach(e=>t.set(e.jobId,e)),this.candidates.openGangs.map(e=>({...e,jobs:e.addableJobIds.map(n=>t.get(n)).filter(Boolean)})).filter(e=>e.jobs.length)}},created(){this.load()},methods:{async load(){this.loading=!0,this.error=null;try{this.candidates=await s.gangCandidates(this.stationId);const t={};this.candidates.suggestions.forEach(e=>{t[e.key]=e.jobs.map(n=>n.jobId)}),this.selected=t}catch(t){this.error=r(t).detail||this.$tc("ld-opus.gang.error")}finally{this.loading=!1}},isChecked(t,e){return(this.selected[t]||[]).includes(e)},toggle(t,e,n){const a=(this.selected[t]||[]).filter(l=>l!==e);this.selected={...this.selected,[t]:n?[...a,e]:a}},selectedCount(t){return(this.selected[t]||[]).length},singleReason(t){const e=(a,l)=>((a==null?void 0:a.key)??null)===((l==null?void 0:l.key)??null),n=this.candidates.single.filter(a=>a.jobId!==t.jobId&&e(a.material,t.material)&&e(a.laminate,t.laminate));return n.length?this.$tc("ld-opus.gang.create.singleReason.otherOrder",0,{jobs:n.map(a=>a.jobNumber).join(", ")}):this.$tc("ld-opus.gang.create.singleReason.noPartner")},orderList(t){return t.map(e=>e.orderNumber||"–").join(", ")},formatDay(t){const[e,n,a]=String(t).slice(0,10).split("-");return a&&n?`${a}.${n}.${e}`:t},dueSpread(t){const e=(t||[]).map(o=>o.dueDate).filter(Boolean).map(o=>String(o).slice(0,10)).sort();if(e.length<2||e[0]===e[e.length-1])return null;let n=0;const a=new Date(`${e[0]}T12:00:00`),l=new Date(`${e[e.length-1]}T12:00:00`);for(;a<l;)a.setDate(a.getDate()+1),a.getDay()!==0&&a.getDay()!==6&&(n+=1);return n>1?{from:e[0],to:e[e.length-1]}:null},area(t){return d(t,{unit:"m²"})},async create(t){await this.run(()=>s.gangCreate({stationId:this.stationId,jobIds:this.selected[t.key],note:this.note.trim()||null}))},async add(t){await this.run(()=>s.gangAction(t.gang.id,"jobs",{jobIds:this.selected[t.gang.id]},t.gang.revision))},async run(t){var e,n;this.busy=!0,this.error=null;try{const{gang:a,warnings:l}=await t();this.createNotificationSuccess({message:this.$tc("ld-opus.gang.create.done",0,{number:a.number,n:a.members.filter(o=>!o.leftAt).length})}),(l||[]).forEach(o=>this.createNotificationWarning({message:o})),this.$emit("changed",a)}catch(a){const l=r(a),o=((n=(e=l.meta)==null?void 0:e.errors)==null?void 0:n.map(i=>i.message))||[];this.error=o.length?o.join(" "):l.detail||this.$tc("ld-opus.gang.error"),await this.load()}finally{this.busy=!1}}}};export{p as default};
