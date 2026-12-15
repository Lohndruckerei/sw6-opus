/**
 * 0.11 (N9): eine Zeile der Prüfliste (checkItem). Links Haken (abhaken) bzw. Ergebnis (Akte), dann Prüfpunkt und
 * Sollwert groß, darunter woher der Sollwert stammt. Im Abhaken je Zeile „Abweichung“, im Ergebnis bei Abweichung der
 * Umleit-Vorschlag (rerouteHint).
 * Testtag 15.12. (A9): mode „overview“ zeigt nur Prüfpunkt, Sollwert und Herkunft, ohne Haken (Verpackung).
 */
export default {
    template: `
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
</div>`,

    emits: ['toggle', 'deviate', 'reroute'],

    props: {
        item: { type: Object, required: true },
        mode: { type: String, default: 'check' },
        checked: { type: Boolean, default: false },
        disabled: { type: Boolean, default: false },
        /** Akte: Umleiten ist am Schritt erlaubt (allowedActions reroute) */
        canReroute: { type: Boolean, default: true },
    },

    computed: {
        resultKey() {
            if (this.item.ok === true) {
                return 'ok';
            }
            return this.item.ok === false ? 'failed' : 'open';
        },
        resultState() {
            return { ok: 'ok', failed: 'err', open: 'off' }[this.resultKey];
        },
        /** „Druck (Mimaki A)“ bzw. nur der Prozess, wenn es keine aktive Station gibt */
        hintLabel() {
            const hint = this.item.rerouteHint;
            return hint.station ? `${hint.processLabel} (${hint.station.name})` : hint.processLabel;
        },
    },
};
