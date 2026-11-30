import{a,o as n}from"./opus-api-CruxuepZ.js";import{R as o,C as l}from"./constants-Db9ZpIHA.js";import{f as r}from"./format-BYUQwuya.js";import"./ld-opus-BRhSWUZ7.js";const{Mixin:u}=Shopware,p={template:`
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

    <div v-else class="lu-station-view__columns">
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
</section>`,mixins:[u.getByName("notification")],emits:["open-job","changed"],props:{station:{type:Object,required:!0},canWork:{type:Boolean,default:!1}},data(){return{queue:null,isLoading:!1,term:"",material:null,busyStep:null,finishing:null,timer:null,termTimer:null}},computed:{openItems(){return this.queue?[...this.queue.waiting,...this.queue.inProgress]:[]},materials(){const t=new Map;return this.openItems.forEach(e=>{const i=e.job.lineItem.material;if(i){const s=t.get(i.key)||{key:i.key,label:i.label,count:0};s.count+=1,t.set(i.key,s)}}),[...t.values()]},columns(){const t=e=>this.material?e.filter(i=>{var s;return((s=i.job.lineItem.material)==null?void 0:s.key)===this.material}):e;return l.map(e=>{var i;return{...e,title:this.$tc(`ld-opus.station.columns.${e.key}`),empty:this.$tc(`ld-opus.station.columnsEmpty.${e.key}`),items:t(((i=this.queue)==null?void 0:i[e.key])||[])}})},hasAnything(){return!!this.queue&&["waiting","inProgress","blocked","done"].some(t=>this.queue[t].length)||!!this.term}},watch:{"station.id"(){this.queue=null,this.material=null,this.load()}},created(){this.load(),this.timer=window.setInterval(()=>{document.visibilityState==="visible"&&!this.finishing&&!this.busyStep&&this.load()},o)},beforeUnmount(){window.clearInterval(this.timer),window.clearTimeout(this.termTimer)},methods:{formatTime:r,onTermInput(){window.clearTimeout(this.termTimer),this.termTimer=window.setTimeout(()=>this.load(),300)},async load(){this.isLoading=!0;try{const t=this.term.trim()?{term:this.term.trim()}:{};this.queue=await n.queue(this.station.id,t),this.$emit("changed",this.queue.station)}catch(t){this.showError(t,"ld-opus.errors.load")}finally{this.isLoading=!1}},async start(t){this.busyStep=t.stepId;try{await n.start(t.stepId,t.status),this.createNotificationSuccess({message:this.$tc("ld-opus.notify.started",0,{number:t.job.jobNumber,station:this.station.name})})}catch(e){this.showError(e,"ld-opus.errors.action")}finally{this.busyStep=null,this.load()}},askFinish(t){this.finishing=t},async finish(t){const e=this.finishing;this.busyStep=e.stepId;try{await n.finish(e.stepId,e.status,t),this.createNotificationSuccess({message:e.nextStation?this.$tc("ld-opus.notify.finishedNext",0,{number:e.job.jobNumber,station:e.nextStation.name}):this.$tc("ld-opus.notify.finishedLast",0,{number:e.job.jobNumber})})}catch(i){this.showError(i,"ld-opus.errors.action")}finally{this.busyStep=null,this.finishing=null,this.load()}},showError(t,e){const{status:i,detail:s}=a(t);if(i===409){this.createNotificationWarning({message:s||this.$tc("ld-opus.errors.conflict")});return}this.createNotificationError({message:s||this.$tc(e)})}}};export{p as default};
