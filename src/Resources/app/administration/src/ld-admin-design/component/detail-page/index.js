/* GENERIERT aus ld-admin-design 4.25.10 (88277fb) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/**
 * Rahmen der Detailseiten (ab 4.4, DESIGN.md 7.29, Korrektur AD2), aus Mensuras `lm-detail-page` (gleich `lv-detail-page`):
 * Smart-Bar mit „Markieren“, Abbrechen/Speichern (Strg+S legt die Seite selbst fest, `shortcuts`), Sprachwechsler, Kopfkarte (7.5) und Reiter (7.4).
 *
 *   <ldd-detail-page :title="name" icon="regular-truck" :status="{ state: 'ok', label: 'Aktiv' }" :tabs="tabs" v-model:active="tab"
 *       :ready="!!item" :is-loading="saving" :can-edit="acl.can('ld_vectura.editor')" v-model:save-success="saved"
 *       :is-new="!route.params.id" @save="save" @cancel="back" @language-change="load">
 *       <template #header-meta>Nr. 4711 · Stuttgart</template>
 *       <template #default="{ active }">…Karten des Reiters…</template>
 *   </ldd-detail-page>
 *
 * Slots: default (bekommt `active`), `header-meta`, `header-chips`, `header-stats` (Kopfkarte rechts), `header-actions` (z. B.
 * `ldd-workplace-jump`), `actions` (weitere Smart-Bar-Knöpfe vor Abbrechen). `language-switch` false blendet den Sprachwechsler aus
 * (Entitäten ohne Übersetzung). Neue Datensätze (`is-new`) werden immer in der Systemsprache angelegt.
 */
export default {
    template: `
<sw-page class="ldd-detail-page" :class="lddDesignClass">
    <template #smart-bar-header>
        <h2>{{ title }}</h2>
    </template>

    <template v-if="languageSwitch" #language-switch>
        <sw-language-switch :disabled="isNew || undefined" @on-change="$emit('language-change', $event)" />
    </template>

    <template #smart-bar-actions>
        <ldd-design-switch />
        <slot name="actions" />
        <mt-button variant="secondary" size="default" :disabled="isLoading || undefined" @click="$emit('cancel')">
            {{ $tc('global.default.cancel') }}
        </mt-button>
        <sw-button-process
            v-if="saveButton"
            :process-success="saveSuccess"
            v-tooltip.bottom="tooltipSave"
            :is-loading="isLoading"
            :disabled="isLoading || !canEdit || undefined"
            variant="primary"
            @update:process-success="$emit('update:saveSuccess', $event)"
            @click.prevent="$emit('save')"
        >
            {{ $tc('global.default.save') }}
        </sw-button-process>
    </template>

    <template #content>
        <sw-card-view class="ldd-detail-page__cards" :class="lddDesignClass">
            <template v-if="!ready">
                <sw-skeleton variant="detail-bold" />
                <sw-skeleton />
            </template>
            <template v-else>
                <sw-language-info v-if="languageSwitch" :entity-description="title" :is-new-entity="isNew" />
                <div class="ldd-header">
                    <span class="ldd-header__icon"><mt-icon :name="icon" size="24px" /></span>
                    <div class="ldd-header__main">
                        <h3 class="ldd-header__title">
                            {{ title }}
                            <ldd-status v-if="status" v-bind="status" />
                        </h3>
                        <div class="ldd-header__meta"><slot name="header-meta" /></div>
                    </div>
                    <div v-if="$slots['header-chips']" class="ldd-header__chips"><slot name="header-chips" /></div>
                    <div v-if="$slots['header-stats']" class="ldd-header__stats"><slot name="header-stats" /></div>
                    <div v-if="$slots['header-actions']" class="ldd-header__actions"><slot name="header-actions" /></div>
                </div>

                <ldd-tabs v-if="tabs.length > 1" :items="tabs" :active="active" :aria-label="title" @select="select" />

                <div class="ldd-detail-page__panels">
                    <slot :active="active" />
                </div>
            </template>
        </sw-card-view>
    </template>
</sw-page>`,

    mixins: [Shopware.Mixin.getByName('ldd-design')],

    emits: ['save', 'cancel', 'update:active', 'update:saveSuccess', 'language-change'],

    props: {
        title: { type: String, required: true },
        icon: { type: String, required: true },
        /** { state, label } für ldd-status */
        status: { type: Object, default: null },
        tabs: { type: Array, default: () => [] },
        active: { type: String, default: 'base' },
        ready: { type: Boolean, required: true },
        isLoading: { type: Boolean, default: false },
        canEdit: { type: Boolean, default: false },
        saveSuccess: { type: Boolean, default: false },
        isNew: { type: Boolean, default: false },
        languageSwitch: { type: Boolean, default: true },
        /** false: nur ansehen (kein Speichern-Knopf, z. B. Protokollseiten) */
        saveButton: { type: Boolean, default: true },
    },

    watch: {
        isNew: {
            immediate: true,
            handler(isNew) {
                // wie sw-product-detail: Neues immer in der Standardsprache anlegen, sonst „Translation required for system language“
                const context = Shopware.Store.get('context');
                if (isNew && this.languageSwitch && !context.isSystemDefaultLanguage) {
                    context.resetLanguageToDefault();
                }
            },
        },
    },

    computed: {
        tooltipSave() {
            if (this.canEdit) {
                return { message: `${this.$device.getSystemKey()} + S`, appearance: 'light' };
            }

            return { showDelay: 300, message: this.$tc('sw-privileges.tooltip.warning'), disabled: this.canEdit, showOnDisabledElements: true };
        },
    },

    methods: {
        select(item) {
            this.$emit('update:active', typeof item === 'string' ? item : item?.name ?? 'base');
        },
    },
};
