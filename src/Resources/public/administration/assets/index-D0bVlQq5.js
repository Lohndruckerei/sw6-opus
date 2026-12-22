import{p as a,U as l}from"./constants-DYNisPPG.js";import{f as o,a as s,g as n}from"./format-CI0EC6MI.js";import{r,p as c}from"./format-CPP2iFCZ.js";const d={template:`
<article
    class="lu-job-card"
    :class="{ 'is--overdue': job.urgency === 'overdue', 'is--express': job.express, 'is--done': item.status === 'done', 'is--blocked': item.status === 'blocked' }"
>
    <header class="lu-job-card__head">
        <a href="#" class="lu-job-card__number" @click.prevent="$emit('open', item)">{{ job.jobNumber }}</a>
        <lu-job-kind-chip :kind="job.kind || null" :counter="job.counter || null" :job-number="job.jobNumber" />
        <ldd-status
            v-if="urgencyState"
            :state="urgencyState"
            :label="$tc('ld-opus.urgency.' + job.urgency)"
        />
        <ldd-chip
            v-if="job.express"
            color="c2"
            icon="regular-exclamation-triangle"
            :label="$tc('ld-opus.job.express')"
        />
        <ldd-chip
            v-if="item.repeatOf"
            color="c2"
            icon="regular-repeat"
            :label="repeatChip"
            :title="item.repeatOf.found ? $tc('ld-opus.repeat.chipHelpJob', 0, { number: item.repeatOf.jobNumber }) : $tc('ld-opus.repeat.chipHelpNotFound')"
        />
        <ldd-chip
            v-if="printChipLabel"
            color="c4"
            icon="regular-printer"
            :label="printChipLabel"
            :title="job.lineItem.printLabel || printChipLabel"
        />
        <ldd-chip
            v-if="item.checklist"
            :color="item.checklist.required ? 'c1' : 'c4'"
            icon="regular-check-square"
            :label="$tc('ld-opus.checklist.chip', item.checklist.count, { n: item.checklist.count })"
            :title="$tc(item.checklist.required ? 'ld-opus.checklist.chipHelpRequired' : 'ld-opus.checklist.chipHelpOptional')"
        />
        <ldd-chip
            v-if="item.gang"
            color="neutral"
            icon="regular-layer-group"
            :label="$tc('ld-opus.gang.chip', 0, { number: item.gang.number, share: Math.round(item.gang.share * 100) })"
            :title="$tc('ld-opus.gang.chipHelp', item.gang.jobCount, { n: item.gang.jobCount, here: item.gang.here })"
        />
        <ldd-chip
            v-if="item.offRoute"
            color="c3"
            icon="regular-shuffle"
            :label="$tc('ld-opus.reroute.offRoute')"
            :title="$tc('ld-opus.reroute.offRouteHelp')"
        />
        <span class="lu-job-card__due" :title="$tc('ld-opus.job.dueDate')">
            <mt-icon name="regular-calendar" size="12px" />
            {{ formatDate(job.dueDate, { weekday: true, year: false }) }}
        </span>
    </header>

    <p class="lu-job-card__label">{{ job.lineItem.label }}</p>
    <p class="lu-job-card__meta">
        {{ customerName }} · <lu-order-link :order="job.order" :line-item-id="job.lineItem.id || null" />
        <template v-if="job.lineItem.material"> · {{ job.lineItem.material.label }}</template>
    </p>
    <p v-if="cardSettings.length" class="lu-job-card__settings">
        <template v-for="(s, i) in cardSettings" :key="s.key"><template v-if="i"> · </template>{{ s.label }}: <strong>{{ s.valueLabel || s.value }}</strong></template>
    </p>

    <p v-if="item.status === 'blocked'" class="lu-job-card__blocked">
        <mt-icon name="regular-ban" size="12px" />
        <span>
            {{ item.blockReason || $tc('ld-opus.station.blockedNoReason') }}
            <template v-if="item.blockReasonCode === 'data_missing'"><br>{{ $tc('ld-opus.problem.dataMissingHint') }}</template>
        </span>
    </p>

    <p v-if="job.replacementSummary" class="lu-replacement-line">
        <mt-icon :name="job.kind === 'REKLA' ? 'regular-exclamation-circle' : 'regular-repeat'" size="12px" />
        <span>{{ job.replacementSummary }}</span>
    </p>
    <p v-if="job.cancelRequested" class="lu-replacement-line is--warn">
        <mt-icon name="regular-exclamation-triangle" size="12px" />
        <span>{{ $tc('ld-opus.replacement.cancelRequestedShort') }}</span>
    </p>

    <p v-if="item.note" class="lu-job-card__note">
        <mt-icon name="regular-info-circle" size="12px" />
        <span>{{ item.note }}</span>
    </p>

    <p class="lu-job-card__flow ldd-muted">
        <template v-if="item.status === 'waiting'">
            {{ $tc('ld-opus.station.waitingSince', 0, { since: since(item.waitingSince) }) }}
            <template v-if="item.previousStation"> · {{ $tc('ld-opus.station.from', 0, { station: item.previousStation.name }) }}</template>
        </template>
        <template v-else-if="item.status === 'in_progress'">
            {{ $tc('ld-opus.station.startedBy', 0, { name: item.startedBy?.name || '–', time: formatDateTime(item.startedAt, { short: true }) }) }}
        </template>
        <template v-else-if="item.status === 'blocked'">
            {{ $tc('ld-opus.station.blockedHint') }}
        </template>
        <template v-else-if="item.status === 'done'">
            {{ $tc('ld-opus.station.finishedBy', 0, { name: item.finishedBy?.name || '–', time: formatDateTime(item.finishedAt, { short: true }) }) }}
        </template>
        <template v-if="item.status !== 'done'">
            · {{ item.nextStation ? $tc('ld-opus.station.next', 0, { station: item.nextStation.name }) : $tc('ld-opus.station.last') }}
        </template>
        <template v-else-if="job.currentStation"> · {{ $tc('ld-opus.station.nowAt', 0, { station: job.currentStation.name }) }}</template>
    </p>

    <!-- Welle 5 (DESIGN.md 7.20/7.30): gemeinsame Aktionsleiste in kompakter Form. Hauptschritt Start bzw. Fertig,
         daneben Problem melden, Umleiten unter „Mehr“. Was die Rolle nicht darf, fehlt (allowedActions, Recht Mitarbeiter,
         „Nur ansehen“). -->
    <footer v-if="cardActions.length" class="lu-job-card__actions">
        <ldd-station-actions compact :actions="cardActions" :busy="busy" @action="onAction" />
    </footer>
</article>`,emits:["start","finish","open","block","unblock","reroute"],props:{item:{type:Object,required:!0},canWork:{type:Boolean,default:!1},busy:{type:Boolean,default:!1}},computed:{cardSettings(){const e=this.job.lineItem&&this.job.lineItem.material?this.job.lineItem.material.label:null;return(this.item.settings||[]).filter(t=>t.value!==null&&t.value!==""&&!(t.key==="material"&&e&&(t.valueLabel||t.value)===e))},printChipLabel(){return c(this.job.lineItem.print,this.$tc.bind(this))},repeatChip(){return r(this.item.repeatOf,this.$tc.bind(this))},job(){return this.item.job},urgencyState(){return l[this.job.urgency]||null},customerName(){return this.job.customer.company||this.job.customer.name},cardActions(){const e=[],t=i=>this.actions.includes(i);return t("start")&&e.push({key:"start",label:this.$tc("ld-opus.actions.start"),icon:"regular-play",main:!0}),t("finish")&&e.push({key:"finish",label:this.$tc("ld-opus.actions.finish"),icon:"regular-checkmark-s",main:!t("start")}),t("unblock")&&e.push({key:"unblock",label:this.$tc("ld-opus.actions.unblock"),icon:"regular-play",main:!0}),t("block")&&e.push({key:"problem",reason:!1}),t("reroute")&&e.push({key:"reroute",reason:!1}),e},actions(){return a(this.item.allowedActions,{canWork:this.canWork}).filter(e=>["start","finish","block","unblock","reroute"].includes(e))}},methods:{formatDate:s,formatDateTime:o,since(e){return n(e,this.$tc.bind(this))},onAction({key:e}){const t={start:"start",finish:"finish",unblock:"unblock",problem:"block",reroute:"reroute"};t[e]&&this.$emit(t[e],this.item)}}};export{d as default};
