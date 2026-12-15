import{p as a,U as s}from"./constants-_LMzsqjQ.js";import{f as o,a as c,s as n,r,p}from"./format-BJY5J10c.js";const d={template:`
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
            v-if="showCollectChip"
            :color="item.collect.status === 'collecting' ? 'c3' : 'c1'"
            icon="regular-truck"
            :label="collectChip"
            :title="collectHelp"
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
            {{ formatDate(job.dueDate) }}
        </span>
    </header>

    <p class="lu-job-card__label">{{ job.lineItem.label }}</p>
    <p class="lu-job-card__meta">
        {{ customerName }} · <lu-order-link :order="job.order" :line-item-id="job.lineItem.id || null" />
        <template v-if="job.lineItem.material"> · {{ job.lineItem.material.label }}</template>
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
        <template v-if="item.status === 'waiting' && item.collect && (item.collect.waitingFor.length || collectPending)">
            {{ collectWaitingText }}
        </template>
        <template v-else-if="item.status === 'waiting'">
            {{ $tc('ld-opus.station.waitingSince', 0, { since: since(item.waitingSince) }) }}
            <template v-if="item.previousStation"> · {{ $tc('ld-opus.station.from', 0, { station: item.previousStation.name }) }}</template>
        </template>
        <template v-else-if="item.status === 'in_progress'">
            {{ $tc('ld-opus.station.startedBy', 0, { name: item.startedBy?.name || '–', time: formatTime(item.startedAt) }) }}
        </template>
        <template v-else-if="item.status === 'blocked'">
            {{ $tc('ld-opus.station.blockedHint') }}
        </template>
        <template v-else-if="item.status === 'done'">
            {{ $tc('ld-opus.station.finishedBy', 0, { name: item.finishedBy?.name || '–', time: formatTime(item.finishedAt) }) }}
        </template>
        <template v-if="item.status !== 'done'">
            · {{ item.nextStation ? $tc('ld-opus.station.next', 0, { station: item.nextStation.name }) : $tc('ld-opus.station.last') }}
        </template>
        <template v-else-if="job.currentStation"> · {{ $tc('ld-opus.station.nowAt', 0, { station: job.currentStation.name }) }}</template>
    </p>

    <footer v-if="actions.length || openShipping" class="lu-job-card__actions">
        <mt-button
            v-if="packStart"
            variant="primary"
            size="large"
            :disabled="busy"
            :title="$tc('ld-opus.shipping.card.startHelp', collectOpen, { n: collectOpen })"
            @click="$emit('pack-start', item)"
        >
            <mt-icon name="regular-box" size="16px" />
            {{ $tc('ld-opus.shipping.card.start') }}
        </mt-button>
        <mt-button
            v-if="openShipping"
            :variant="shippingReady && !packStart ? 'primary' : 'secondary'"
            :size="shippingReady && !packStart ? 'large' : 'small'"
            :disabled="busy"
            @click="$emit('shipping', { item, finish: shippingReady })"
        >
            <mt-icon :name="item.collect.pickup && shippingReady ? 'regular-checkmark-s' : 'regular-truck'" :size="shippingReady && !packStart ? '16px' : '14px'" />
            {{ $tc(shippingReady ? (item.collect.pickup ? 'ld-opus.shipping.card.finishPickup' : 'ld-opus.shipping.card.finish') : 'ld-opus.shipping.card.open') }}
        </mt-button>
        <mt-button
            v-if="actions.includes('start')"
            variant="primary"
            size="large"
            :disabled="busy"
            @click="$emit('start', item)"
        >
            <mt-icon name="regular-play" size="16px" />
            {{ $tc('ld-opus.actions.start') }}
        </mt-button>
        <mt-button
            v-if="actions.includes('finish')"
            :variant="actions.includes('start') ? 'secondary' : 'primary'"
            size="large"
            :disabled="busy"
            @click="$emit('finish', item)"
        >
            <mt-icon name="regular-checkmark-s" size="16px" />
            {{ $tc('ld-opus.actions.finish') }}
        </mt-button>
        <mt-button
            v-if="actions.includes('unblock')"
            variant="primary"
            size="large"
            :disabled="busy"
            @click="$emit('unblock', item)"
        >
            <mt-icon name="regular-play" size="16px" />
            {{ $tc('ld-opus.actions.unblock') }}
        </mt-button>
        <mt-button
            v-if="actions.includes('block')"
            class="lu-job-card__problem"
            variant="secondary"
            size="small"
            :disabled="busy"
            @click="$emit('block', item)"
        >
            <mt-icon name="regular-exclamation-triangle" size="14px" />
            {{ $tc('ld-opus.actions.block') }}
        </mt-button>
        <mt-button
            v-if="actions.includes('reroute')"
            class="lu-job-card__reroute"
            variant="secondary"
            size="small"
            :disabled="busy"
            @click="$emit('reroute', item)"
        >
            <mt-icon name="regular-shuffle" size="14px" />
            {{ $tc('ld-opus.actions.reroute') }}
        </mt-button>
    </footer>
</article>`,emits:["start","finish","open","block","unblock","reroute","shipping","pack-start"],props:{item:{type:Object,required:!0},canWork:{type:Boolean,default:!1},shippingHeld:{type:Boolean,default:!1},busy:{type:Boolean,default:!1}},computed:{printChipLabel(){return p(this.job.lineItem.print,this.$tc.bind(this))},repeatChip(){return r(this.item.repeatOf,this.$tc.bind(this))},job(){return this.item.job},showCollectChip(){const t=this.item.collect;return!!t&&t.status!=="done"&&(t.total>1||t.status==="collecting")},collectChip(){const t=this.item.collect;return this.$tc(t.pickup?"ld-opus.shipping.card.chipPickup":"ld-opus.shipping.card.chip",0,{arrived:t.arrived,total:t.total})},collectHelp(){const t=this.item.collect;return t.waitingFor.length||this.collectPending?this.$tc("ld-opus.shipping.card.chipHelpWaiting",0,{label:t.label,jobs:this.collectWaitingList}):this.$tc("ld-opus.shipping.card.chipHelpReady",0,{label:t.label})},collectPending(){var t;return((t=this.item.collect)==null?void 0:t.pending)||0},collectWaitingList(){const t=this.collectPending?this.$tc("ld-opus.shipping.pending.count",this.collectPending,{n:this.collectPending}):null;return[this.waitingForText,t].filter(Boolean).join(", ")},collectWaitingText(){return this.$tc("ld-opus.shipping.card.waitingFor",0,{jobs:this.collectWaitingList})},waitingForText(){var t;return(((t=this.item.collect)==null?void 0:t.waitingFor)||[]).map(e=>{var l;const i=[(l=e.station)==null?void 0:l.name,e.blocked?this.$tc("ld-opus.shipping.card.blocked"):null].filter(Boolean);return i.length?`${e.jobNumber} (${i.join(", ")})`:e.jobNumber}).join(", ")},groupActions(){var t;return Array.isArray((t=this.item.collect)==null?void 0:t.allowedActions)?this.item.collect.allowedActions:null},packStart(){var t;return this.canWork&&this.item.status!=="blocked"&&!!((t=this.groupActions)!=null&&t.includes("start"))},collectOpen(){const t=this.item.collect;return t?Math.max(t.total-(t.started||0),1):1},shippingReady(){var t;return!this.canWork||this.item.status==="blocked"?!1:this.groupActions?this.groupActions.includes("finish")||this.groupActions.includes("pickupReady"):((t=this.item.collect)==null?void 0:t.status)==="ready"&&!this.shippingHeld},openShipping(){return!!this.item.collect&&this.item.status!=="done"},urgencyState(){return s[this.job.urgency]||null},customerName(){return this.job.customer.company||this.job.customer.name},actions(){return a(this.item.allowedActions,{canWork:this.canWork}).filter(t=>["start","finish","block","unblock","reroute"].includes(t)).filter(t=>!(t==="start"&&this.packStart))}},methods:{formatDate:c,formatTime:o,since(t){return n(t,(...e)=>this.$tc(...e))}}};export{d as default};
