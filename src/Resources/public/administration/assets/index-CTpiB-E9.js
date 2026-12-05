import{p as i,U as a}from"./constants-DRDmYo6g.js";import{f as s,a as o,s as l,r as c}from"./format-rggefMwl.js";const u={template:`
<article
    class="lu-job-card"
    :class="{ 'is--overdue': job.urgency === 'overdue', 'is--express': job.express, 'is--done': item.status === 'done', 'is--blocked': item.status === 'blocked' }"
>
    <header class="lu-job-card__head">
        <a href="#" class="lu-job-card__number" @click.prevent="$emit('open', item)">{{ job.jobNumber }}</a>
        <lu-status
            v-if="urgencyState"
            :state="urgencyState"
            :label="$tc('ld-opus.urgency.' + job.urgency)"
        />
        <lu-chip
            v-if="job.express"
            color="c2"
            icon="regular-exclamation-triangle"
            :label="$tc('ld-opus.job.express')"
        />
        <lu-chip
            v-if="item.repeatOf"
            color="c2"
            icon="regular-repeat"
            :label="repeatChip"
            :title="item.repeatOf.found ? $tc('ld-opus.repeat.chipHelpJob', 0, { number: item.repeatOf.jobNumber }) : $tc('ld-opus.repeat.chipHelpNotFound')"
        />
        <lu-chip
            v-if="item.checklist"
            :color="item.checklist.required ? 'c1' : 'c4'"
            icon="regular-check-square"
            :label="$tc('ld-opus.checklist.chip', item.checklist.count, { n: item.checklist.count })"
            :title="$tc(item.checklist.required ? 'ld-opus.checklist.chipHelpRequired' : 'ld-opus.checklist.chipHelpOptional')"
        />
        <lu-chip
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
        {{ customerName }} · {{ $tc('ld-opus.job.order', 0, { number: job.order.orderNumber }) }}
        <template v-if="job.lineItem.material"> · {{ job.lineItem.material.label }}</template>
    </p>

    <p v-if="item.status === 'blocked'" class="lu-job-card__blocked">
        <mt-icon name="regular-ban" size="12px" />
        <span>{{ item.blockReason || $tc('ld-opus.station.blockedNoReason') }}</span>
    </p>

    <p v-if="item.note" class="lu-job-card__note">
        <mt-icon name="regular-info-circle" size="12px" />
        <span>{{ item.note }}</span>
    </p>

    <p class="lu-job-card__flow lu-muted">
        <template v-if="item.status === 'waiting'">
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

    <footer v-if="actions.length" class="lu-job-card__actions">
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
</article>`,emits:["start","finish","open","block","unblock","reroute"],props:{item:{type:Object,required:!0},canWork:{type:Boolean,default:!1},busy:{type:Boolean,default:!1}},computed:{repeatChip(){return c(this.item.repeatOf,this.$tc.bind(this))},job(){return this.item.job},urgencyState(){return a[this.job.urgency]||null},customerName(){return this.job.customer.company||this.job.customer.name},actions(){return i(this.item.allowedActions,{canWork:this.canWork}).filter(e=>["start","finish","block","unblock","reroute"].includes(e))}},methods:{formatDate:o,formatTime:s,since(e){return l(e,(...t)=>this.$tc(...t))}}};export{u as default};
