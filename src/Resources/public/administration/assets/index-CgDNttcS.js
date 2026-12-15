const t={template:`
<div class="lu-check-row">
    <mt-checkbox
        v-if="mode === 'check'"
        class="lu-check-row__box"
        :checked="checked"
        :disabled="disabled"
        :label="item.label"
        :help-text="item.expectedLabel ? $tc('ld-opus.checklist.checkHelpExpected', 0, { expected: item.expectedLabel }) : $tc('ld-opus.checklist.checkHelp')"
        @update:checked="$emit('toggle', $event)"
    />
    <span v-else-if="mode === 'overview'" class="lu-check-row__label">{{ item.label }}</span>
    <template v-else>
        <ldd-status :state="resultState" :label="$tc('ld-opus.checklist.results.' + resultKey)" />
        <span class="lu-check-row__label">{{ item.label }}</span>
    </template>

    <span class="lu-check-row__expected" :class="{ 'is--empty': item.expected === null && item.type !== 'text' }">
        <template v-if="item.type !== 'text'">{{ item.expectedLabel || '–' }}</template>
    </span>

    <button
        v-if="mode === 'check' && !disabled"
        type="button"
        class="lu-check-row__deviate"
        :title="$tc('ld-opus.checklist.deviateHelp')"
        @click="$emit('deviate')"
    >
        <mt-icon name="regular-exclamation-triangle" size="12px" /> {{ $tc('ld-opus.checklist.deviate') }}
    </button>

    <mt-button
        v-if="mode === 'result' && item.ok === false && item.rerouteHint && canReroute"
        class="lu-check-row__reroute"
        variant="secondary"
        size="small"
        @click="$emit('reroute', item.rerouteHint)"
    >
        <mt-icon name="regular-shuffle" size="14px" />
        {{ $tc('ld-opus.checklist.rerouteTo', 0, { target: hintLabel }) }}
    </mt-button>

    <small v-if="item.source || (mode === 'check' && item.rerouteHint)" class="ldd-muted lu-check-row__source">
        <template v-if="item.source">{{ $tc('ld-opus.checklist.source', 0, { process: item.source.processLabel, station: item.source.stationName || '–' }) }}</template>
        <template v-if="item.source && mode === 'check' && item.rerouteHint"> · </template>
        <template v-if="mode === 'check' && item.rerouteHint">{{ $tc('ld-opus.checklist.hint', 0, { target: hintLabel }) }}</template>
    </small>
</div>`,emits:["toggle","deviate","reroute"],props:{item:{type:Object,required:!0},mode:{type:String,default:"check"},checked:{type:Boolean,default:!1},disabled:{type:Boolean,default:!1},canReroute:{type:Boolean,default:!0}},computed:{resultKey(){return this.item.ok===!0?"ok":this.item.ok===!1?"failed":"open"},resultState(){return{ok:"ok",failed:"err",open:"off"}[this.resultKey]},hintLabel(){const e=this.item.rerouteHint;return e.station?`${e.processLabel} (${e.station.name})`:e.processLabel}}};export{t as default};
