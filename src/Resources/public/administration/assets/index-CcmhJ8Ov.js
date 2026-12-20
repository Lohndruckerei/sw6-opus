import{p as s,U as a}from"./constants-_LMzsqjQ.js";import{f as n,a as o,g as c}from"./format-CI0EC6MI.js";import{r,p}from"./format-CPP2iFCZ.js";const d={template:`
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
        <template v-if="item.status === 'waiting' && item.collect && (item.collect.waitingFor.length || collectPending)">
            {{ collectWaitingText }}
        </template>
        <template v-else-if="item.status === 'waiting'">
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

    <!-- Welle 5 (DESIGN.md 7.20/7.30): gemeinsame Aktionsleiste in kompakter Form. Hauptschritt Start bzw. Fertig (an der
         Sammelstation „Verpacken beginnen“ bzw. „Versand fertig“), daneben Problem melden, Umleiten unter „Mehr“. Was die Rolle
         nicht darf, fehlt (allowedActions, Recht Mitarbeiter, „Nur ansehen“). „Sendung öffnen“ ist Ansehen und bleibt daneben. -->
    <footer v-if="cardActions.length || showShippingLink" class="lu-job-card__actions">
        <ldd-station-actions v-if="cardActions.length" compact :actions="cardActions" :busy="busy" @action="onAction" />
        <mt-button
            v-if="showShippingLink"
            class="lu-job-card__shipping"
            variant="secondary"
            size="small"
            :disabled="busy"
            @click="$emit('shipping', { item, finish: false })"
        >
            <mt-icon name="regular-truck" size="12px" />
            {{ $tc('ld-opus.shipping.card.open') }}
        </mt-button>
    </footer>
</article>`,emits:["start","finish","open","block","unblock","reroute","shipping","pack-start"],props:{item:{type:Object,required:!0},canWork:{type:Boolean,default:!1},shippingHeld:{type:Boolean,default:!1},busy:{type:Boolean,default:!1}},computed:{cardSettings(){const t=this.job.lineItem&&this.job.lineItem.material?this.job.lineItem.material.label:null;return(this.item.settings||[]).filter(e=>e.value!==null&&e.value!==""&&!(e.key==="material"&&t&&(e.valueLabel||e.value)===t))},printChipLabel(){return p(this.job.lineItem.print,this.$tc.bind(this))},repeatChip(){return r(this.item.repeatOf,this.$tc.bind(this))},job(){return this.item.job},showCollectChip(){const t=this.item.collect;return!!t&&t.status!=="done"&&(t.total>1||t.status==="collecting")},collectChip(){const t=this.item.collect;return this.$tc(t.pickup?"ld-opus.shipping.card.chipPickup":"ld-opus.shipping.card.chip",0,{arrived:t.arrived,total:t.total})},collectHelp(){const t=this.item.collect;return t.waitingFor.length||this.collectPending?this.$tc("ld-opus.shipping.card.chipHelpWaiting",0,{label:t.label,jobs:this.collectWaitingList}):this.$tc("ld-opus.shipping.card.chipHelpReady",0,{label:t.label})},collectPending(){var t;return((t=this.item.collect)==null?void 0:t.pending)||0},collectWaitingList(){const t=this.collectPending?this.$tc("ld-opus.shipping.pending.count",this.collectPending,{n:this.collectPending}):null;return[this.waitingForText,t].filter(Boolean).join(", ")},collectWaitingText(){return this.$tc("ld-opus.shipping.card.waitingFor",0,{jobs:this.collectWaitingList})},waitingForText(){var t;return(((t=this.item.collect)==null?void 0:t.waitingFor)||[]).map(e=>{var l;const i=[(l=e.station)==null?void 0:l.name,e.blocked?this.$tc("ld-opus.shipping.card.blocked"):null].filter(Boolean);return i.length?`${e.jobNumber} (${i.join(", ")})`:e.jobNumber}).join(", ")},groupActions(){var t;return Array.isArray((t=this.item.collect)==null?void 0:t.allowedActions)?this.item.collect.allowedActions:null},packStart(){var t;return this.canWork&&this.item.status!=="blocked"&&!!((t=this.groupActions)!=null&&t.includes("start"))},collectOpen(){const t=this.item.collect;return t?Math.max(t.total-(t.started||0),1):1},shippingReady(){var t;return!this.canWork||this.item.status==="blocked"?!1:this.groupActions?this.groupActions.includes("finish")||this.groupActions.includes("pickupReady"):((t=this.item.collect)==null?void 0:t.status)==="ready"&&!this.shippingHeld},openShipping(){return!!this.item.collect&&this.item.status!=="done"},urgencyState(){return a[this.job.urgency]||null},customerName(){return this.job.customer.company||this.job.customer.name},cardActions(){const t=[],e=l=>this.actions.includes(l);this.packStart?t.push({key:"pack",label:this.$tc("ld-opus.shipping.card.start"),icon:"regular-box",main:!0,tooltip:this.$tc("ld-opus.shipping.card.startHelp",this.collectOpen,{n:this.collectOpen})}):this.shippingReady&&t.push({key:"ship",main:!0,label:this.$tc(this.item.collect.pickup?"ld-opus.shipping.card.finishPickup":"ld-opus.shipping.card.finish"),icon:this.item.collect.pickup?"regular-checkmark-s":"regular-truck"});const i=t.length>0;return e("start")&&t.push({key:"start",label:this.$tc("ld-opus.actions.start"),icon:"regular-play",main:!i}),e("finish")&&t.push({key:"finish",label:this.$tc("ld-opus.actions.finish"),icon:"regular-checkmark-s",main:!i&&!e("start")}),e("unblock")&&t.push({key:"unblock",label:this.$tc("ld-opus.actions.unblock"),icon:"regular-play",main:!i}),e("block")&&t.push({key:"problem",reason:!1}),e("reroute")&&t.push({key:"reroute",reason:!1}),t},showShippingLink(){return this.openShipping&&!(this.shippingReady&&!this.packStart)},actions(){return s(this.item.allowedActions,{canWork:this.canWork}).filter(t=>["start","finish","block","unblock","reroute"].includes(t)).filter(t=>!(t==="start"&&this.packStart))}},methods:{formatDate:o,formatDateTime:n,since(t){return c(t,this.$tc.bind(this))},onAction({key:t}){const e={start:"start",finish:"finish",unblock:"unblock",problem:"block",reroute:"reroute",pack:"pack-start"};t==="ship"?this.$emit("shipping",{item:this.item,finish:!0}):e[t]&&this.$emit(e[t],this.item)}}};export{d as default};
