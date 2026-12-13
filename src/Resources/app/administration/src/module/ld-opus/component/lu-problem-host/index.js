import opusApi, { apiError, http, headers } from '../../service/opus-api';
import { setProblemHost, clearProblemHost, stepIdOf, workspacesFromActions } from '../../problem-host';

/**
 * 0.18: Host des Opus-Dialogs „Problem melden“ für Ordos Seitenleiste (problem-host.js). Lädt die Akte zum Schritt
 * (GET step/{id}) und die Arbeitsplätze aus Ordos Knöpfen, zeigt lu-problem-modal und meldet über step/{id}/block
 * (holdJob, workspaceId). Ordo legt die Aufgabe aus opus.step.problem_reported an.
 */
export default {
    template: `
<div class="lu-problem-host">
    <lu-problem-modal
        v-if="job && step"
        :job-number="job.jobNumber"
        :station-name="stationName"
        :busy="busy"
        :error="error"
        :checklist="step.checklist || null"
        :already-blocked="step.status === 'blocked'"
        :workspaces="workspaces"
        @close="close(false)"
        @confirm="submit"
    />
</div>`,

    mixins: [Shopware.Mixin.getByName('notification')],

    data() {
        return { request: null, job: null, step: null, workspaces: [], busy: false, error: null };
    },

    computed: {
        stationName() {
            return this.step?.station?.name || this.step?.process?.label || '';
        },
    },

    created() {
        setProblemHost(this);
    },

    beforeUnmount() {
        clearProblemHost(this);
    },

    methods: {
        open(context) {
            if (this.request) {
                this.close(false);
            }
            return new Promise((resolve) => {
                this.request = { context, resolve };
                this.load(context);
            });
        },

        async load(context) {
            const stepId = stepIdOf(context.stepKey);
            try {
                const job = await opusApi.stepJob(stepId);
                const step = (job.steps || []).find((s) => s.id === stepId) || null;
                if (!step || !['waiting', 'in_progress', 'blocked'].includes(step.status)) {
                    this.createNotificationInfo({ message: this.$tc('ld-opus.problem.notOpen') });
                    this.close(false);
                    return;
                }
                this.workspaces = await this.loadWorkspaces(context);
                this.job = job;
                this.step = step;
            } catch (error) {
                this.createNotificationError({ message: apiError(error).detail || this.$tc('ld-opus.errors.action') });
                this.close(false);
            }
        },

        async loadWorkspaces(context) {
            if (!context.ordoOrderId || !context.positionId) {
                return [];
            }
            try {
                const { data } = await http().get(`/_action/ld-ordo/order/${context.ordoOrderId}/actions`, { headers: headers() });
                return workspacesFromActions(data, context.positionId);
            } catch {
                return [];
            }
        },

        async submit({ reasonCode, note, checkKeys, holdJob, workspaceId }) {
            this.busy = true;
            this.error = null;
            const status = this.step.status;
            try {
                await opusApi.block(this.step.id, status, reasonCode, note, checkKeys, { holdJob: status === 'blocked' ? false : holdJob, workspaceId });
                this.createNotificationWarning({
                    message: this.$tc(holdJob && status !== 'blocked' ? 'ld-opus.notify.blocked' : 'ld-opus.notify.problemReported', 0, { number: this.job.jobNumber, station: this.stationName }),
                });
                this.close(true);
            } catch (error) {
                const { status: code, meta, detail } = apiError(error);
                if (code === 422) {
                    this.error = (meta?.errors || []).map((e) => e.message).join(' ') || detail;
                    return;
                }
                this.createNotificationError({ message: detail || this.$tc('ld-opus.errors.action') });
                this.close(false);
            } finally {
                this.busy = false;
            }
        },

        close(done) {
            const request = this.request;
            this.request = null;
            this.job = null;
            this.step = null;
            this.workspaces = [];
            this.error = null;
            request?.resolve(done);
        },
    },
};
