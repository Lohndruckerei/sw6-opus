const t={done:"regular-checkmark-xs",current:"regular-circle",blocked:"regular-exclamation-triangle",skipped:"regular-minus-xs"},s={template:`
<ol class="ldd-order-path" :aria-label="$tc('ldd-design.orderPath.label')">
    <li
        v-for="step in steps"
        :key="step.key"
        class="ldd-order-path__step"
        :class="'is--' + (step.state || 'planned')"
        :aria-current="step.state === 'current' ? 'step' : null"
    >
        <a v-if="step.to" href="#" class="ldd-order-path__link" :title="step.hint || ''" @click.prevent="open(step)">
            <mt-icon v-if="icon(step)" :name="icon(step)" size="12px" />
            <span>{{ step.label }}</span>
        </a>
        <span v-else class="ldd-order-path__link" :title="step.hint || ''" @click="$emit('select', step)">
            <mt-icon v-if="icon(step)" :name="icon(step)" size="12px" />
            <span>{{ step.label }}</span>
        </span>
    </li>
</ol>`,emits:["select"],props:{steps:{type:Array,required:!0}},methods:{icon(e){return t[e.state||"planned"]||null},open(e){this.$emit("select",e),this.$router.push(e.to)}}};export{s as default};
