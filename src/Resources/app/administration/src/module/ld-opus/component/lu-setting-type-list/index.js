import setupApi from '../../service/setup-api';
import { apiError } from '../../service/opus-api';

const { Mixin } = Shopware;

export const KIND_ICONS = { select: 'regular-list', number: 'regular-hashtag', bool: 'regular-check-square', text: 'regular-align-left' };

/**
 * Einstellungsarten pflegen (Admin-API 0.7, KONZEPT-STATIONEN 3): Felder wie „Druckmodus“ (Auswahl) oder „Max. Breite“
 * (Zahl), die an Stationen als Fähigkeit und Vorgabe, in Regeln („Einstellung setzen“) und am Laufzettel vorkommen.
 * Schlüssel und Typ sind nach dem Anlegen fest. Lesen mit ld_opus.viewer, Pflege mit ld_opus.admin.
 */
export default {
    template: `
<section class="lu-setting-type-list">
    <ldd-info-card name="setup-setting-types" :title="$tc('ld-opus.setup.settingTypes.infoTitle')">
        {{ $tc('ld-opus.setup.settingTypes.infoText') }}
    </ldd-info-card>

    <div class="lu-setup__actions">
        <mt-button
            v-tooltip="{ message: $tc('ld-opus.setup.noPermission'), disabled: canAdmin }"
            variant="primary"
            :disabled="!canAdmin"
            @click="editing = {}"
        >
            <mt-icon name="regular-plus-circle" size="16px" />
            {{ $tc('ld-opus.setup.settingTypes.create') }}
        </mt-button>
    </div>

    <div v-if="types.length" class="lu-setup__scroll">
        <table class="lu-setup__table">
            <thead>
                <tr>
                    <th>{{ $tc('ld-opus.setup.settingTypes.columnName') }}</th>
                    <th>{{ $tc('ld-opus.setup.settingTypes.columnKind') }}</th>
                    <th>{{ $tc('ld-opus.setup.settingTypes.columnValues') }}</th>
                    <th>{{ $tc('ld-opus.setup.stations.columnStatus') }}</th>
                    <th class="lu-setup__actions-col"><span class="lu-visually-hidden">{{ $tc('ld-opus.setup.columnActions') }}</span></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="type in types" :key="type.id" :class="{ 'is--inactive': !type.active }">
                    <td>
                        <div class="ldd-namecell">
                            <span class="ldd-sicon" :class="{ 'is--off': !type.active }"><mt-icon :name="kindIcon(type.kind)" size="18px" /></span>
                            <div>
                                <a href="#" @click.prevent="editing = type">{{ type.label }}</a>
                                <small><code>{{ type.key }}</code></small>
                            </div>
                        </div>
                    </td>
                    <td>
                        <ldd-chip color="c2" :icon="kindIcon(type.kind)" :label="$tc('ld-opus.setup.settingTypes.kinds.' + type.kind)" />
                        <ldd-chip v-if="type.repeat" color="c4" icon="regular-repeat" :label="$tc('ld-opus.setup.settingTypes.repeatChip')" :title="$tc('ld-opus.setup.settingTypes.helpRepeat')" />
                    </td>
                    <td>
                        <template v-if="type.kind === 'select'">
                            <ldd-chip
                                v-for="option in type.options"
                                :key="option.key"
                                color="c1"
                                :label="option.active === false ? $tc('ld-opus.setup.stations.inactiveStation', 0, { name: option.label }) : option.label"
                            />
                        </template>
                        <span v-else-if="type.kind === 'number'" class="ldd-muted">{{ type.unit || $tc('ld-opus.setup.settingTypes.noUnit') }}</span>
                        <span v-else class="ldd-muted">–</span>
                    </td>
                    <td>
                        <ldd-status v-if="!type.active" state="off" :label="$tc('ld-opus.setup.inactive')" />
                        <ldd-status v-else-if="!type.helpText" state="warn" :label="$tc('ld-opus.setup.settingTypes.noHelp')" />
                        <ldd-status v-else state="ok" :label="$tc('ld-opus.setup.active')" />
                    </td>
                    <td class="lu-setup__actions-col">
                        <sw-context-button>
                            <sw-context-menu-item @click="editing = type">
                                {{ $tc(canAdmin ? 'ld-opus.setup.edit' : 'ld-opus.setup.view') }}
                            </sw-context-menu-item>
                            <sw-context-menu-item @click="logFor = type">{{ $tc('ld-opus.setup.history') }}</sw-context-menu-item>
                            <sw-context-menu-item
                                v-tooltip="{ message: deleteHint(type), disabled: canAdmin && !type.inUse }"
                                variant="danger"
                                :disabled="!canAdmin || type.inUse"
                                @click="deleting = type"
                            >
                                {{ $tc('ld-opus.setup.delete') }}
                            </sw-context-menu-item>
                        </sw-context-button>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

    <mt-empty-state
        v-else-if="!isLoading"
        :headline="$tc('ld-opus.setup.settingTypes.emptyTitle')"
        :description="$tc('ld-opus.setup.settingTypes.emptyText')"
        icon="regular-sliders-v"
        :button-text="canAdmin ? $tc('ld-opus.setup.settingTypes.create') : null"
        @button-click="editing = {}"
    />

    <div v-if="editing">
        <lu-setting-type-modal :setting-type="editing" :can-admin="canAdmin" @close="editing = null" @saved="onSaved" />
    </div>

    <div v-if="deleting">
        <sw-modal class="lu-modal" :class="lddDesignClass" :title="$tc('ld-opus.setup.settingTypes.deleteTitle', 0, { name: deleting.label })" variant="small" @modal-close="deleting = null">
            <p>{{ $tc('ld-opus.setup.settingTypes.deleteText') }}</p>
            <template #modal-footer>
                <mt-button variant="secondary" size="small" @click="deleting = null">{{ $tc('global.default.cancel') }}</mt-button>
                <mt-button variant="critical" size="small" :disabled="isSaving" @click="remove">{{ $tc('ld-opus.setup.settingTypes.deleteButton') }}</mt-button>
            </template>
        </sw-modal>
    </div>

    <div v-if="logFor">
        <sw-modal class="lu-modal" :class="lddDesignClass" :title="$tc('ld-opus.setup.historyTitle', 0, { name: logFor.label })" @modal-close="logFor = null">
            <lu-change-log kind="settingType" :item-id="logFor.id" />
            <template #modal-footer>
                <mt-button variant="secondary" size="small" @click="logFor = null">{{ $tc('ld-opus.setup.close') }}</mt-button>
            </template>
        </sw-modal>
    </div>
</section>`,

    mixins: [Mixin.getByName('notification'), Shopware.Mixin.getByName('ldd-design')],

    emits: ['changed'],

    props: {
        canAdmin: { type: Boolean, default: false },
    },

    data() {
        return { types: [], isLoading: false, isSaving: false, editing: null, deleting: null, logFor: null };
    },

    created() {
        this.load();
    },

    methods: {
        kindIcon(kind) {
            return KIND_ICONS[kind] || 'regular-sliders-v';
        },

        async load() {
            this.isLoading = true;
            try {
                this.types = (await setupApi.settingTypes()).settingTypes;
            } catch (error) {
                this.createNotificationError({ message: apiError(error).detail || this.$tc('ld-opus.errors.load') });
            } finally {
                this.isLoading = false;
            }
        },

        deleteHint(type) {
            if (!this.canAdmin) {
                return this.$tc('ld-opus.setup.noPermission');
            }
            return type.inUse ? this.$tc('ld-opus.setup.settingTypes.inUseHint') : '';
        },

        async remove() {
            const type = this.deleting;
            this.isSaving = true;
            try {
                await setupApi.deleteSettingType(type.id);
                this.createNotificationSuccess({ message: this.$tc('ld-opus.setup.settingTypes.deleted', 0, { name: type.label }) });
                this.$emit('changed');
            } catch (error) {
                const { status, detail } = apiError(error);
                (status === 409 ? this.createNotificationWarning : this.createNotificationError)({ message: detail || this.$tc('ld-opus.errors.action') });
            } finally {
                this.deleting = null;
                this.isSaving = false;
                this.load();
            }
        },

        onSaved() {
            this.editing = null;
            this.$emit('changed');
            this.load();
        },
    },
};
