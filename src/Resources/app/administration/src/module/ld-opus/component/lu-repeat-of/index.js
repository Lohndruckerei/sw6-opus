import { JOB_DESIGN } from '../../constants';
import { repeatLabel } from '../../format';

/** Darstellung der Ergebnisse (admin-job.schema.json#/$defs/repeatSetting, repeatMachine): nie nur Farbe, immer Wort. */
const SETTING_DESIGN = {
    applied: 'ok',
    capability: 'warn',
    not_in_route: 'off',
};

const MACHINE_DESIGN = {
    chosen: 'ok',
    inactive: 'off',
    deleted: 'off',
    other_process: 'off',
    capability: 'warn',
    excluded: 'err',
    pinned: 'off',
};

/**
 * 0.9 (N3): Karte „Wie Vorauftrag“ in der Akte (job.repeatOf, Schnappschuss beim Anlegen). Zeigt, auf welche frühere
 * Bestellung sich der Kunde bezieht, was Opus davon übernommen hat (Einstellungen, Maschine) und was nicht, dazu die
 * Druckdaten des Vorauftrags als Verweis. Die Akte des Vorauftrags öffnet sich über den Link (Ereignis open-job).
 */
export default {
    template: `
<div class="lu-repeat-of">
    <p class="lu-repeat-of__head">
        <ldd-chip color="c2" icon="regular-repeat" :label="headLabel" />
        <ldd-chip v-if="repeatOf.source === 'reorder'" color="c4" icon="regular-undo" :label="$tc('ld-opus.repeat.sourceReorder')" :title="$tc('ld-opus.repeat.sourceReorderHelp')" />
    </p>
    <p v-if="repeatOf.lineItemLabel" class="lu-repeat-of__label">{{ repeatOf.lineItemLabel }}</p>

    <p v-if="repeatOf.found && repeatOf.jobId" class="lu-repeat-of__job">
        <a href="#" @click.prevent="$emit('open-job', repeatOf.jobId)">
            {{ $tc('ld-opus.repeat.openJob', 0, { number: repeatOf.jobNumber }) }}
        </a>
        <ldd-status v-if="repeatOf.jobStatus" :state="jobDesign" :label="$tc('ld-opus.jobStatus.' + repeatOf.jobStatus)" />
    </p>
    <p v-else class="lu-repeat-of__notfound">
        <mt-icon name="regular-info-circle" size="12px" />
        <span>{{ repeatOf.info || $tc('ld-opus.repeat.notFound') }}</span>
    </p>

    <p v-if="repeatOf.found && repeatOf.info" class="ldd-muted lu-repeat-of__info">{{ repeatOf.info }}</p>

    <template v-if="repeatOf.settings.length">
        <h3 class="lu-repeat-of__title">{{ $tc('ld-opus.repeat.settingsTitle') }}</h3>
        <ul class="lu-repeat-of__list">
            <li v-for="setting in repeatOf.settings" :key="setting.processId + setting.key">
                <ldd-status :state="settingDesign(setting)" :label="$tc('ld-opus.repeat.settingResults.' + setting.result)" />
                <span><span class="ldd-muted">{{ setting.processLabel }} · {{ setting.label }}:</span> <strong>{{ setting.valueLabel }}</strong></span>
            </li>
        </ul>
    </template>

    <template v-if="repeatOf.machines.length">
        <h3 class="lu-repeat-of__title">{{ $tc('ld-opus.repeat.machinesTitle') }}</h3>
        <ul class="lu-repeat-of__list">
            <li v-for="machine in repeatOf.machines" :key="machine.processId">
                <ldd-status :state="machineDesign(machine)" :label="$tc('ld-opus.repeat.machineResults.' + machine.result)" />
                <span><span class="ldd-muted">{{ machine.processLabel }}:</span> <strong>{{ machine.station ? machine.station.name : '–' }}</strong></span>
            </li>
        </ul>
    </template>

    <template v-if="repeatOf.files.length || repeatOf.filesReused">
        <h3 class="lu-repeat-of__title">{{ $tc('ld-opus.repeat.filesTitle') }}</h3>
        <p v-if="repeatOf.filesReused" class="ldd-muted lu-repeat-of__reused">{{ $tc('ld-opus.repeat.filesReused') }}</p>
        <ul v-if="repeatOf.files.length" class="lu-repeat-of__list">
            <li v-for="file in repeatOf.files" :key="file.name + file.versionNumber">
                <mt-icon name="regular-file-text" size="12px" />
                <span>
                    {{ file.name }}
                    <span class="ldd-muted">· {{ $tc('ld-opus.repeat.fileVersion', 0, { version: file.versionNumber }) }}<template v-if="file.pageCount"> · {{ $tc('ld-opus.repeat.filePages', file.pageCount, { n: file.pageCount }) }}</template></span>
                </span>
            </li>
        </ul>
    </template>
</div>`,

    emits: ['open-job'],

    props: {
        repeatOf: { type: Object, required: true },
    },

    computed: {
        headLabel() {
            return repeatLabel(this.repeatOf, this.$tc.bind(this));
        },

        jobDesign() {
            return JOB_DESIGN[this.repeatOf.jobStatus] || 'off';
        },
    },

    methods: {
        settingDesign(setting) {
            return SETTING_DESIGN[setting.result] || 'off';
        },

        machineDesign(machine) {
            return MACHINE_DESIGN[machine.result] || 'off';
        },
    },
};
