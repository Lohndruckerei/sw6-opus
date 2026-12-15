const a={template:`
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
</sw-page>`,mixins:[Shopware.Mixin.getByName("ldd-design")],emits:["save","cancel","update:active","update:saveSuccess","language-change"],props:{title:{type:String,required:!0},icon:{type:String,required:!0},status:{type:Object,default:null},tabs:{type:Array,default:()=>[]},active:{type:String,default:"base"},ready:{type:Boolean,required:!0},isLoading:{type:Boolean,default:!1},canEdit:{type:Boolean,default:!1},saveSuccess:{type:Boolean,default:!1},isNew:{type:Boolean,default:!1},languageSwitch:{type:Boolean,default:!0},saveButton:{type:Boolean,default:!0}},watch:{isNew:{immediate:!0,handler(e){const t=Shopware.Store.get("context");e&&this.languageSwitch&&!t.isSystemDefaultLanguage&&t.resetLanguageToDefault()}}},computed:{tooltipSave(){return this.canEdit?{message:`${this.$device.getSystemKey()} + S`,appearance:"light"}:{showDelay:300,message:this.$tc("sw-privileges.tooltip.warning"),disabled:this.canEdit,showOnDisabledElements:!0}}},methods:{select(e){this.$emit("update:active",typeof e=="string"?e:(e==null?void 0:e.name)??"base")}}};export{a as default};
