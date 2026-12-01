import { URGENCY_DESIGN } from '../../constants';
import { formatDate, formatTime, since } from '../../format';

/**
 * Karte eines Arbeitsschritts in der Stationsansicht (queueItem aus dem Vertrag). Große Knöpfe (KONZEPT 3, E10):
 * „Start“ und „Fertig“ nur, wenn der Schritt sie erlaubt und der Benutzer das Recht ld_opus.worker hat.
 * Keine Preise – der Vertrag liefert keine.
 */
export default {
    template: `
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
    </footer>
</article>`,

    emits: ['start', 'finish', 'open'],

    props: {
        item: { type: Object, required: true },
        canWork: { type: Boolean, default: false },
        busy: { type: Boolean, default: false },
    },

    computed: {
        job() {
            return this.item.job;
        },
        urgencyState() {
            return URGENCY_DESIGN[this.job.urgency] || null;
        },
        customerName() {
            return this.job.customer.company || this.job.customer.name;
        },
        actions() {
            return this.canWork ? (this.item.allowedActions || []) : [];
        },
    },

    methods: {
        formatDate,
        formatTime,
        since(value) {
            return since(value, (...args) => this.$tc(...args));
        },
    },
};
