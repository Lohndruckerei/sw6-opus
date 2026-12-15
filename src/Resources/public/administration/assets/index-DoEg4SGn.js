import{c as n,G as o}from"./constants-_LMzsqjQ.js";import{f as p,a}from"./format-CI0EC6MI.js";const u={template:`
<article class="lu-shipment" :class="'is--' + group.status" :aria-label="group.label">
    <header class="lu-shipment__head">
        <span class="ldd-sicon"><mt-icon :name="group.pickup ? 'regular-user' : 'regular-truck'" size="16px" /></span>
        <h2 class="lu-shipment__title">{{ group.label }}</h2>
        <ldd-status :state="design" :label="statusLabel" />
        <ldd-chip v-if="group.origin === 'manual'" color="c4" icon="regular-user" :label="$tc('ld-opus.shipping.origin.manual')"
            :title="$tc('ld-opus.shipping.origin.manualHelp')" />
        <ldd-chip v-else-if="group.origin === 'release'" color="c3" icon="regular-forward" :label="$tc('ld-opus.shipping.origin.release')"
            :title="$tc('ld-opus.shipping.origin.releaseHelp')" />
        <ldd-chip v-else-if="group.origin === 'complaint'" color="c2" icon="regular-exclamation-circle" :label="$tc('ld-opus.shipping.origin.complaint')"
            :title="$tc('ld-opus.shipping.origin.complaintHelp')" />
        <ldd-chip v-else-if="group.origin === 'partial'" color="c3" icon="regular-boxes" :label="$tc('ld-opus.shipping.origin.partial')"
            :title="fromLabel ? $tc('ld-opus.shipping.origin.partialHelpFrom', 0, { label: fromLabel }) : $tc('ld-opus.shipping.origin.partialHelp')" />
        <span class="lu-shipment__due" :title="$tc('ld-opus.shipping.dueHelp')">
            <mt-icon name="regular-calendar" size="12px" />
            {{ group.dueDate ? formatDate(group.dueDate, { weekday: true, year: false }) : $tc('ld-opus.shipping.noDue') }}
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
            <mt-icon name="regular-map-marker" size="12px" /> <span class="ldd-muted">{{ $tc('ld-opus.shipping.noAddress') }}</span>
        </template>
        <ldd-chip v-if="group.shippingMethod" :color="carrierColor(group.shippingMethod.name)" icon="regular-truck" :label="group.shippingMethod.name"
            :title="$tc('ld-opus.shipping.methodHelp')" />
    </p>

    <ul class="lu-shipment__jobs">
        <li v-for="job in group.jobs" :key="job.jobId" class="lu-shipment__job" :class="'is--' + jobState(job)">
            <ldd-status :state="jobDesign(job)" :label="jobLabel(job)" />
            <a href="#" class="lu-shipment__job-number" @click.prevent="$emit('open-job', job.jobId)">{{ job.jobNumber }}</a>
            <lu-job-kind-chip :kind="job.kind || null" :job-number="job.jobNumber" />
            <span class="lu-shipment__job-label">{{ job.lineItemLabel }}</span>
            <span class="ldd-muted lu-shipment__job-where">{{ jobWhere(job) }}</span>
            <span v-if="jobActions(job).length" class="lu-shipment__job-actions">
                <mt-button v-if="jobActions(job).includes('unblock')" variant="secondary" size="small" :disabled="busy"
                    @click="$emit('job-action', { action: 'unblock', job, group })">
                    <mt-icon name="regular-play" size="14px" /> {{ $tc('ld-opus.actions.unblock') }}
                </mt-button>
                <mt-button v-if="jobActions(job).includes('block')" variant="secondary" size="small" :disabled="busy"
                    @click="$emit('job-action', { action: 'block', job, group })">
                    <mt-icon name="regular-exclamation-triangle" size="14px" /> {{ $tc('ld-opus.actions.block') }}
                </mt-button>
            </span>
        </li>
        <li v-for="pos in pendingPositions" :key="'pending-' + pos.lineItemId" class="lu-shipment__job is--pending"
            :title="$tc('ld-opus.shipping.pending.help')">
            <ldd-status state="warn" :label="$tc('ld-opus.shipping.job.missing')" />
            <span class="lu-shipment__job-number">{{ pos.positionNumber }}</span>
            <span class="lu-shipment__job-label">{{ pos.lineItemLabel }}</span>
            <span class="ldd-muted lu-shipment__job-where">
                {{ $tc('ld-opus.shipping.pending.where') }} · {{ $tc('ld-opus.shipping.job.quantity', pos.quantity, { n: pos.quantity }) }}
            </span>
        </li>
    </ul>

    <p v-if="group.release" class="lu-shipment__release">
        <mt-icon name="regular-forward" size="12px" />
        <span>
            {{ $tc('ld-opus.shipping.releasedBy', 0, { reason: group.release.reason, name: group.release.by?.name || '–', time: formatDateTime(group.release.at, { short: true }) }) }}
        </span>
    </p>

    <div v-if="group.status === 'done'" class="lu-shipment__done">
        <p>
            <mt-icon name="regular-checkmark-s" size="12px" />
            {{ $tc(group.pickup ? 'ld-opus.shipping.donePickupBy' : 'ld-opus.shipping.doneBy', 0, { name: group.finishedBy?.name || '–', time: formatDateTime(group.finishedAt, { short: true }) }) }}
        </p>
        <p v-if="!group.pickup">
            <strong>{{ $tc('ld-opus.shipping.trackingTitle') }}:</strong>
            <template v-if="group.trackingCodes.length">
                <code v-for="code in group.trackingCodes" :key="code" class="lu-shipment__code">{{ code }}</code>
            </template>
            <span v-else class="ldd-muted">{{ $tc('ld-opus.shipping.trackingNone') }}</span>
        </p>
        <p v-if="!group.pickup" class="ldd-muted">
            {{ $tc(group.notifyCustomer ? 'ld-opus.shipping.notified' : 'ld-opus.shipping.notNotified') }}
            · {{ $tc(group.vecturaShipmentId ? 'ld-opus.shipping.reported' : 'ld-opus.shipping.notReported') }}
        </p>
    </div>

    <p v-if="heldBack" class="lu-shipment__held">
        <mt-icon name="regular-ban" size="12px" />
        <span>{{ $tc(group.pickup ? 'ld-opus.shipping.heldBackPickup' : 'ld-opus.shipping.heldBack') }}</span>
    </p>
    <p v-else-if="group.status === 'collecting' && missingCount" class="ldd-muted lu-shipment__hint">
        <mt-icon name="regular-info-circle" size="12px" />
        <span>{{ $tc('ld-opus.shipping.collectingHint', missingCount, { n: missingCount }) }}</span>
    </p>
    <p v-if="group.status === 'collecting' && pendingPositions.length" class="lu-shipment__hint lu-shipment__pending">
        <mt-icon name="regular-clock" size="12px" />
        <span>
            {{ $tc('ld-opus.shipping.pending.hint', pendingPositions.length, { n: pendingPositions.length }) }}
            {{ $tc('ld-opus.shipping.pending.releaseHint') }}
        </span>
    </p>

    <footer v-if="actions.length" class="lu-shipment__actions">
        <mt-button v-if="actions.includes('start')" variant="primary" size="large" :disabled="busy" @click="$emit('action', { action: 'start', group })"
            :title="$tc('ld-opus.shipping.startHelp')">
            <mt-icon name="regular-box" size="16px" /> {{ $tc('ld-opus.shipping.startButton') }}
        </mt-button>
        <mt-button v-if="actions.includes('finish')" :variant="actions.includes('start') ? 'secondary' : 'primary'" size="large" :disabled="busy" @click="$emit('action', { action: 'finish', group })">
            <mt-icon name="regular-truck" size="16px" /> {{ $tc('ld-opus.shipping.finishButton') }}
        </mt-button>
        <mt-button v-if="actions.includes('pickupReady')" :variant="actions.includes('start') ? 'secondary' : 'primary'" size="large" :disabled="busy" @click="$emit('action', { action: 'pickupReady', group })">
            <mt-icon name="regular-checkmark-s" size="16px" /> {{ $tc('ld-opus.shipping.pickupButton') }}
        </mt-button>
        <mt-button v-if="actions.includes('move')" variant="secondary" size="small" :disabled="busy" @click="$emit('action', { action: 'move', group })">
            <mt-icon name="regular-exchange-s" size="14px" /> {{ $tc('ld-opus.shipping.moveButton') }}
        </mt-button>
        <mt-button v-if="actions.includes('release')" variant="secondary" size="small" :disabled="busy" @click="$emit('action', { action: 'release', group })"
            :title="$tc('ld-opus.shipping.releaseHelp')">
            <mt-icon name="regular-forward" size="14px" /> {{ $tc('ld-opus.shipping.releaseButton') }}
        </mt-button>
    </footer>
</article>`,emits:["action","open-job","job-action"],props:{group:{type:Object,required:!0},canWork:{type:Boolean,default:!1},canPlan:{type:Boolean,default:!1},busy:{type:Boolean,default:!1},groups:{type:Array,default:()=>[]}},computed:{design(){return this.group.status==="ready"&&this.heldBack?"err":o[this.group.status]||"off"},statusLabel(){const t=this.group;return t.status==="collecting"?this.$tc("ld-opus.shipping.status.collecting",0,{arrived:t.arrived,total:t.total}):t.status==="done"?this.$tc(t.pickup?"ld-opus.shipping.status.donePickup":"ld-opus.shipping.status.done"):this.$tc(this.heldBack?"ld-opus.shipping.status.readyHeld":"ld-opus.shipping.status.ready")},fromLabel(){const t=this.group.fromGroupId&&this.groups.find(i=>i.id===this.group.fromGroupId);return t?t.label:null},missing(){return this.group.jobs.filter(t=>t.jobStatus!=="cancelled"&&!t.arrived)},pendingPositions(){return this.group.status==="done"?[]:this.group.pendingPositions||[]},missingCount(){return this.missing.length+this.pendingPositions.length},heldBack(){return this.group.status==="ready"&&this.group.jobs.some(t=>t.jobStatus!=="cancelled"&&t.arrived&&t.blocked)},addressLine(){const t=this.group.address;return[t.company,t.name,t.street,`${t.zipcode} ${t.city}`,t.countryIso].filter(Boolean).join(", ")},actions(){const t={start:this.canWork,move:this.canWork||this.canPlan,release:this.canPlan,finish:this.canWork,pickupReady:this.canWork};return(this.group.allowedActions||[]).filter(i=>t[i])}},methods:{formatDate:a,formatDateTime:p,carrierColor:n,jobActions(t){return!this.canWork||this.group.status==="done"?[]:(t.allowedActions||[]).filter(i=>i==="block"||i==="unblock")},jobState(t){return t.jobStatus==="cancelled"?"cancelled":this.group.status==="done"?"done":t.blocked?"blocked":t.arrived&&t.started?"started":t.arrived?"arrived":"missing"},jobDesign(t){return{cancelled:"off",blocked:"err",done:"ok",started:"ok",arrived:"ok",missing:"warn"}[this.jobState(t)]},jobLabel(t){const i=this.jobState(t);return i==="done"?this.$tc(this.group.pickup?"ld-opus.shipping.job.donePickup":"ld-opus.shipping.job.done"):this.$tc(`ld-opus.shipping.job.${i}`)},jobWhere(t){const i=this.jobState(t);return i==="blocked"?(t.currentStation?`${t.currentStation.name}: `:"")+t.blocked.reason:i==="missing"?t.currentStation?this.$tc("ld-opus.station.nowAt",0,{station:t.currentStation.name}):this.$tc("ld-opus.shipping.job.notStarted"):this.quantityText(t)},quantityText(t){const i=t.groupQuantity??t.quantity,e=t.shippedQuantity||0;let s=i===t.quantity?this.$tc("ld-opus.shipping.job.quantity",t.quantity,{n:t.quantity}):this.$tc("ld-opus.shipping.job.quantityOf",i,{n:i,total:t.quantity});return e&&(s+=" · "+this.$tc(this.group.pickup?"ld-opus.shipping.job.shippedPickup":"ld-opus.shipping.job.shipped",e,{n:e})),s}}};export{u as default};
