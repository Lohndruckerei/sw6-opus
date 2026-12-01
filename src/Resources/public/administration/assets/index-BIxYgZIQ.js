import{a as l,o}from"./opus-api-n_xJmA-E.js";import{R as c,C as m}from"./constants-DoxC6oSJ.js";import{f as h}from"./format-BYUQwuya.js";import"./ld-opus-DX7iIVIS.js";const{Mixin:b}=Shopware,k={template:`
<section class="lu-station-view">
    <lu-info-card name="station" :title="$tc('ld-opus.station.infoTitle')">
        {{ $tc('ld-opus.station.infoText') }}
    </lu-info-card>

    <div class="lu-station-view__toolbar">
        <mt-text-field
            v-model="term"
            class="lu-station-view__term"
            :label="$tc('ld-opus.station.filterLabel')"
            :help-text="$tc('ld-opus.station.filterHelp')"
            :placeholder="$tc('ld-opus.station.filterPlaceholder')"
            @update:model-value="onTermInput"
        />
        <div v-if="materials.length > 1" class="lu-filters" role="group" :aria-label="$tc('ld-opus.station.materialLabel')">
            <button
                type="button"
                class="lu-filter"
                :class="{ 'is--active': !material }"
                :aria-pressed="!material ? 'true' : 'false'"
                @click="material = null"
            >
                {{ $tc('ld-opus.station.materialAll') }} <b>{{ openItems.length }}</b>
            </button>
            <button
                v-for="entry in materials"
                :key="entry.key"
                type="button"
                class="lu-filter"
                :class="{ 'is--active': material === entry.key }"
                :aria-pressed="material === entry.key ? 'true' : 'false'"
                @click="material = entry.key"
            >
                {{ entry.label }} <b>{{ entry.count }}</b>
            </button>
        </div>
        <span class="lu-station-view__spacer"></span>
        <span v-if="queue" class="lu-muted lu-station-view__stand">
            {{ $tc('ld-opus.station.upcoming', queue.upcoming, { n: queue.upcoming }) }} ·
            {{ $tc('ld-opus.station.updated', 0, { time: formatTime(queue.generatedAt) }) }}
        </span>
        <mt-button variant="secondary" size="small" :disabled="isLoading" @click="load">
            <mt-icon name="regular-sync" size="14px" />
            {{ $tc('ld-opus.station.reload') }}
        </mt-button>
    </div>

    <mt-empty-state
        v-if="queue && !hasAnything"
        :headline="$tc('ld-opus.station.emptyTitle', 0, { station: station.name })"
        :description="$tc('ld-opus.station.emptyText')"
        icon="regular-checkmark-s"
        :button-text="$tc('ld-opus.station.reload')"
        @button-click="load"
    />

    <div v-else class="lu-station-view__columns" :class="'lu-station-view__columns--' + columns.length">
        <section
            v-for="column in columns"
            :key="column.key"
            class="lu-station-view__column"
            :class="'lu-station-view__column--' + column.key"
            :aria-label="column.title"
        >
            <h2 class="lu-station-view__column-title">
                <mt-icon :name="column.icon" size="16px" />
                {{ column.title }}
                <span class="lu-station-view__count">{{ column.items.length }}</span>
            </h2>
            <lu-job-card
                v-for="item in column.items"
                :key="item.stepId"
                :item="item"
                :can-work="canWork"
                :busy="busyStep === item.stepId"
                @start="start"
                @finish="askFinish"
                @block="blocking = $event"
                @unblock="unblocking = $event"
                @open="$emit('open-job', $event.job.id)"
            />
            <p v-if="!column.items.length" class="lu-station-view__none lu-muted">{{ column.empty }}</p>
        </section>
    </div>

    <lu-finish-modal
        v-if="finishing"
        :job-number="finishing.job.jobNumber"
        :station-name="station.name"
        :next-station="finishing.nextStation"
        :busy="busyStep === finishing.stepId"
        @close="finishing = null"
        @confirm="finish"
    />

    <lu-problem-modal
        v-if="blocking"
        :job-number="blocking.job.jobNumber"
        :station-name="station.name"
        :busy="busyStep === blocking.stepId"
        :error="modalError"
        @close="blocking = null; modalError = null"
        @confirm="block"
    />

    <lu-note-modal
        v-if="unblocking"
        :title="$tc('ld-opus.unblock.title', 0, { number: unblocking.job.jobNumber, station: station.name })"
        :text="unblocking.blockReason ? $tc('ld-opus.unblock.textReason', 0, { reason: unblocking.blockReason }) : $tc('ld-opus.unblock.text')"
        :label="$tc('ld-opus.unblock.note')"
        :help="$tc('ld-opus.unblock.noteHelp')"
        :placeholder="$tc('ld-opus.unblock.notePlaceholder')"
        :button="$tc('ld-opus.unblock.button')"
        :busy="busyStep === unblocking.stepId"
        @close="unblocking = null"
        @confirm="unblock"
    />
</section>`,mixins:[b.getByName("notification")],emits:["open-job","changed"],props:{station:{type:Object,required:!0},canWork:{type:Boolean,default:!1}},data(){return{queue:null,isLoading:!1,term:"",material:null,busyStep:null,finishing:null,blocking:null,unblocking:null,modalError:null,timer:null,termTimer:null}},computed:{openItems(){return this.queue?[...this.queue.waiting,...this.queue.inProgress,...this.queue.blocked||[]]:[]},materials(){const e=new Map;return this.openItems.forEach(t=>{const i=t.job.lineItem.material;if(i){const s=e.get(i.key)||{key:i.key,label:i.label,count:0};s.count+=1,e.set(i.key,s)}}),[...e.values()]},columns(){const e=t=>this.material?t.filter(i=>{var s;return((s=i.job.lineItem.material)==null?void 0:s.key)===this.material}):t;return m.map(t=>{var i;return{...t,title:this.$tc(`ld-opus.station.columns.${t.key}`),empty:this.$tc(`ld-opus.station.columnsEmpty.${t.key}`),items:e(((i=this.queue)==null?void 0:i[t.key])||[])}}).filter(t=>!t.hideEmpty||t.items.length)},hasAnything(){return!!this.queue&&["waiting","inProgress","blocked","done"].some(e=>(this.queue[e]||[]).length)||!!this.term}},watch:{"station.id"(){this.queue=null,this.material=null,this.load()}},created(){this.load(),this.timer=window.setInterval(()=>{document.visibilityState==="visible"&&!this.finishing&&!this.blocking&&!this.unblocking&&!this.busyStep&&this.load()},c)},beforeUnmount(){window.clearInterval(this.timer),window.clearTimeout(this.termTimer)},methods:{formatTime:h,onTermInput(){window.clearTimeout(this.termTimer),this.termTimer=window.setTimeout(()=>this.load(),300)},async load(){this.isLoading=!0;try{const e=this.term.trim()?{term:this.term.trim()}:{};this.queue=await o.queue(this.station.id,e),this.$emit("changed",this.queue.station)}catch(e){this.showError(e,"ld-opus.errors.load")}finally{this.isLoading=!1}},async start(e){this.busyStep=e.stepId;try{await o.start(e.stepId,e.status),this.createNotificationSuccess({message:this.$tc("ld-opus.notify.started",0,{number:e.job.jobNumber,station:this.station.name})})}catch(t){this.showError(t,"ld-opus.errors.action")}finally{this.busyStep=null,this.load()}},askFinish(e){this.finishing=e},async finish(e){const t=this.finishing;this.busyStep=t.stepId;try{await o.finish(t.stepId,t.status,e),this.createNotificationSuccess({message:t.nextStation?this.$tc("ld-opus.notify.finishedNext",0,{number:t.job.jobNumber,station:t.nextStation.name}):this.$tc("ld-opus.notify.finishedLast",0,{number:t.job.jobNumber})})}catch(i){this.showError(i,"ld-opus.errors.action")}finally{this.busyStep=null,this.finishing=null,this.load()}},async block({reasonCode:e,note:t}){const i=this.blocking;this.busyStep=i.stepId,this.modalError=null;try{await o.block(i.stepId,i.status,e,t),this.createNotificationWarning({message:this.$tc("ld-opus.notify.blocked",0,{number:i.job.jobNumber,station:this.station.name})}),this.blocking=null}catch(s){const{status:a,meta:n,detail:r}=l(s);if(a===422){this.modalError=((n==null?void 0:n.errors)||[]).map(u=>u.message).join(" ")||r;return}this.blocking=null,this.showError(s,"ld-opus.errors.action")}finally{this.busyStep=null,this.blocking||this.load()}},async unblock(e){const t=this.unblocking;this.busyStep=t.stepId;try{await o.unblock(t.stepId,e),this.createNotificationSuccess({message:this.$tc("ld-opus.notify.unblocked",0,{number:t.job.jobNumber,station:this.station.name})})}catch(i){this.showError(i,"ld-opus.errors.action")}finally{this.busyStep=null,this.unblocking=null,this.load()}},showError(e,t){const{status:i,detail:s}=l(e);if(i===409){this.createNotificationWarning({message:s||this.$tc("ld-opus.errors.conflict")});return}this.createNotificationError({message:s||this.$tc(t)})}}};export{k as default};
