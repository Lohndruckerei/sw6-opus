const e={template:`
<fieldset class="ldd-choice-list" :class="lddDesignClass" :disabled="disabled">
    <legend v-if="label" class="ldd-choice-list__label">{{ label }}</legend>
    <p v-if="!options.length" class="ldd-choice-list__empty">{{ emptyText || $tc('ldd-design.route.noChoice') }}</p>
    <label
        v-for="option in options"
        :key="String(option.value)"
        class="ldd-choice-list__option"
        :class="{ 'is--active': option.value === modelValue, 'is--disabled': option.disabled }"
    >
        <input
            type="radio"
            :name="name"
            :checked="option.value === modelValue"
            :disabled="!!option.disabled"
            @change="$emit('update:modelValue', option.value)"
        />
        <span class="ldd-choice-list__main">
            <span class="ldd-choice-list__title">{{ option.title }}</span>
            <span v-for="tag in option.tags || []" :key="tag" class="ldd-choice-list__tag">{{ tag }}</span>
            <span v-for="warning in option.warnings || []" :key="warning" class="ldd-choice-list__warning">
                <mt-icon name="regular-exclamation-triangle" size="12px" /> {{ warning }}
            </span>
            <span v-if="option.disabled && option.reason" class="ldd-choice-list__reason">{{ option.reason }}</span>
        </span>
        <span v-if="option.meta" class="ldd-choice-list__meta">{{ option.meta }}</span>
    </label>
</fieldset>`,mixins:[Shopware.Mixin.getByName("ldd-design")],emits:["update:modelValue"],props:{modelValue:{type:[String,Number],default:null},options:{type:Array,default:()=>[]},label:{type:String,default:""},emptyText:{type:String,default:""},disabled:{type:Boolean,default:!1}},data(){return{name:`ldd-choice-${Math.random().toString(36).slice(2,8)}`}}};export{e as default};
