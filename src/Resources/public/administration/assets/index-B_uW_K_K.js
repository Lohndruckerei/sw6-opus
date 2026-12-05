import{c as s,G as i}from"./constants-DwCn9dwO.js";import{f as a,a as n}from"./format-rggefMwl.js";const l={template:`
<article class="lu-shipment" :class="'is--' + group.status" :aria-label="group.label">
    <header class="lu-shipment__head">
        <span class="lu-sicon"><mt-icon :name="group.pickup ? 'regular-user' : 'regular-truck'" size="16px" /></span>
        <h2 class="lu-shipment__title">{{ group.label }}</h2>
        <lu-status :state="design" :label="statusLabel" />
        <lu-chip v-if="group.origin === 'manual'" color="c4" icon="regular-user" :label="$tc('ld-opus.shipping.origin.manual')"
            :title="$tc('ld-opus.shipping.origin.manualHelp')" />
        <lu-chip v-else-if="group.origin === 'release'" color="c3" icon="regular-forward" :label="$tc('ld-opus.shipping.origin.release')"
            :title="$tc('ld-opus.shipping.origin.releaseHelp')" />
        <span class="lu-shipment__due" :title="$tc('ld-opus.shipping.dueHelp')">
            <mt-icon name="regular-calendar" size="12px" />
            {{ group.dueDate ? formatDate(group.dueDate) : $tc('ld-opus.shipping.noDue') }}
        </span>
    </header>

    <p class="lu-shipment__target">
        <template v-if="group.pickup">
            <mt-icon name="regular-user" size="12px" /> {{ $tc('ld-opus.shipping.pickupTarget') }}
        </template>
        <template v-else-if="group.address">
            <mt-icon name="regular-map-marker" size="12px" />
            <span>{{ addressLine }}</span>
        </template>
        <template v-else>
            <mt-icon name="regular-map-marker" size="12px" /> <span class="lu-muted">{{ $tc('ld-opus.shipping.noAddress') }}</span>
        </template>
        <lu-chip v-if="group.shippingMethod" :color="carrierColor(group.shippingMethod.name)" icon="regular-truck" :label="group.shippingMethod.name"
            :title="$tc('ld-opus.shipping.methodHelp')" />
    </p>

    <ul class="lu-shipment__jobs">
        <li v-for="job in group.jobs" :key="job.jobId" class="lu-shipment__job" :class="'is--' + jobState(job)">
            <lu-status :state="jobDesign(job)" :label="jobLabel(job)" />
            <a href="#" class="lu-shipment__job-number" @click.prevent="$emit('open-job', job.jobId)">{{ job.jobNumber }}</a>
            <span class="lu-shipment__job-label">{{ job.lineItemLabel }}</span>
            <span class="lu-muted lu-shipment__job-where">{{ jobWhere(job) }}</span>
        </li>
    </ul>

    <p v-if="group.release" class="lu-shipment__release">
        <mt-icon name="regular-forward" size="12px" />
        <span>
            {{ $tc('ld-opus.shipping.releasedBy', 0, { reason: group.release.reason, name: group.release.by?.name || '–', time: formatTime(group.release.at) }) }}
        </span>
    </p>

    <div v-if="group.status === 'done'" class="lu-shipment__done">
        <p>
            <mt-icon name="regular-checkmark-s" size="12px" />
            {{ $tc(group.pickup ? 'ld-opus.shipping.donePickupBy' : 'ld-opus.shipping.doneBy', 0, { name: group.finishedBy?.name || '–', time: formatTime(group.finishedAt) }) }}
        </p>
        <p v-if="!group.pickup">
            <strong>{{ $tc('ld-opus.shipping.trackingTitle') }}:</strong>
            <template v-if="group.trackingCodes.length">
                <code v-for="code in group.trackingCodes" :key="code" class="lu-shipment__code">{{ code }}</code>
            </template>
            <span v-else class="lu-muted">{{ $tc('ld-opus.shipping.trackingNone') }}</span>
        </p>
        <p v-if="!group.pickup" class="lu-muted">
            {{ $tc(group.notifyCustomer ? 'ld-opus.shipping.notified' : 'ld-opus.shipping.notNotified') }}
            · {{ $tc(group.vecturaShipmentId ? 'ld-opus.shipping.reported' : 'ld-opus.shipping.notReported') }}
        </p>
    </div>

    <p v-if="heldBack" class="lu-shipment__held">
        <mt-icon name="regular-ban" size="12px" />
        <span>{{ $tc('ld-opus.shipping.heldBack') }}</span>
    </p>
    <p v-else-if="group.status === 'collecting' && missing.length" class="lu-muted lu-shipment__hint">
        <mt-icon name="regular-info-circle" size="12px" />
        <span>{{ $tc('ld-opus.shipping.collectingHint', missing.length, { n: missing.length }) }}</span>
    </p>

    <footer v-if="actions.length" class="lu-shipment__actions">
        <mt-button v-if="actions.includes('finish')" variant="primary" size="large" :disabled="busy" @click="$emit('action', { action: 'finish', group })">
            <mt-icon name="regular-truck" size="16px" /> {{ $tc('ld-opus.shipping.finishButton') }}
        </mt-button>
        <mt-button v-if="actions.includes('pickupReady')" variant="primary" size="large" :disabled="busy" @click="$emit('action', { action: 'pickupReady', group })">
            <mt-icon name="regular-checkmark-s" size="16px" /> {{ $tc('ld-opus.shipping.pickupButton') }}
        </mt-button>
        <mt-button v-if="actions.includes('move')" variant="secondary" size="small" :disabled="busy" @click="$emit('action', { action: 'move', group })">
            <mt-icon name="regular-exchange-s" size="14px" /> {{ $tc('ld-opus.shipping.moveButton') }}
        </mt-button>
        <mt-button v-if="actions.includes('release')" variant="secondary" size="small" :disabled="busy" @click="$emit('action', { action: 'release', group })">
            <mt-icon name="regular-forward" size="14px" /> {{ $tc('ld-opus.shipping.releaseButton') }}
        </mt-button>
    </footer>
</article>`,emits:["action","open-job"],props:{group:{type:Object,required:!0},canWork:{type:Boolean,default:!1},canPlan:{type:Boolean,default:!1},busy:{type:Boolean,default:!1}},computed:{design(){return this.group.status==="ready"&&this.heldBack?"err":i[this.group.status]||"off"},statusLabel(){const e=this.group;return e.status==="collecting"?this.$tc("ld-opus.shipping.status.collecting",0,{arrived:e.arrived,total:e.total}):e.status==="done"?this.$tc(e.pickup?"ld-opus.shipping.status.donePickup":"ld-opus.shipping.status.done"):this.$tc(this.heldBack?"ld-opus.shipping.status.readyHeld":"ld-opus.shipping.status.ready")},missing(){return this.group.jobs.filter(e=>e.jobStatus!=="cancelled"&&!e.arrived)},heldBack(){return this.group.status==="ready"&&this.group.jobs.some(e=>e.jobStatus!=="cancelled"&&e.arrived&&e.blocked)},addressLine(){const e=this.group.address;return[e.company,e.name,e.street,`${e.zipcode} ${e.city}`,e.countryIso].filter(Boolean).join(", ")},actions(){const e={move:this.canWork||this.canPlan,release:this.canPlan,finish:this.canWork,pickupReady:this.canWork};return(this.group.allowedActions||[]).filter(t=>e[t])}},methods:{formatDate:n,formatTime:a,carrierColor:s,jobState(e){return e.jobStatus==="cancelled"?"cancelled":e.blocked?"blocked":this.group.status==="done"?"done":e.arrived?"arrived":"missing"},jobDesign(e){return{cancelled:"off",blocked:"err",done:"ok",arrived:"ok",missing:"warn"}[this.jobState(e)]},jobLabel(e){const t=this.jobState(e);return t==="done"?this.$tc(this.group.pickup?"ld-opus.shipping.job.donePickup":"ld-opus.shipping.job.done"):this.$tc(`ld-opus.shipping.job.${t}`)},jobWhere(e){const t=this.jobState(e);return t==="blocked"?(e.currentStation?`${e.currentStation.name}: `:"")+e.blocked.reason:t==="missing"?e.currentStation?this.$tc("ld-opus.station.nowAt",0,{station:e.currentStation.name}):this.$tc("ld-opus.shipping.job.notStarted"):this.$tc("ld-opus.shipping.job.quantity",e.quantity,{n:e.quantity})}}};export{l as default};
