const a={template:`
<article
    class="ldd-work-card"
    :class="[lddDesignClass, { 'is--dense': dense, 'is--selected': selected, 'is--clickable': clickable, 'is--grouped': hasPositions }]"
    :tabindex="clickable ? 0 : null"
    @click="onCardClick"
    @keydown.enter.self="open"
>
    <header class="ldd-work-card__head">
        <label v-if="selectable && !hasPositions" class="ldd-work-card__check" @click.stop>
            <input type="checkbox" :checked="selected" :aria-label="$tc('ldd-design.workCard.select', 0, { number })" @change="$emit('update:selected', $event.target.checked)" />
        </label>
        <h3 class="ldd-work-card__title">
            <span class="ldd-work-card__number">{{ number }}</span>
            <span v-if="customer" class="ldd-work-card__customer">{{ customer }}</span>
        </h3>
        <span v-for="flag in flags" :key="flag.key" class="ldd-work-card__flag">
            <ldd-chip :label="flag.label" :color="flag.color || 'c1'" />
        </span>
        <span class="ldd-work-card__meta">
            <ldd-urgency-chip v-if="due || days" :due="due" :days="days" />
            <ldd-status v-if="status" :state="status.state" :label="status.label" />
            <slot name="chips" />
        </span>
        <div v-if="dense && !hasPositions" class="ldd-work-card__foot is--inline" @click.stop>
            <slot name="footer"><span /></slot>
            <ldd-work-card-actions :actions="actions" :next-step="nextStep" :busy="busy" @action="onAction" @next="onNext(null, $event)" @substep="onSubstep(null, $event)" />
        </div>
    </header>

    <div v-if="quantity || $slots.content" class="ldd-work-card__content">
        <span v-if="quantity" class="ldd-work-card__quantity">{{ quantity }}</span>
        <slot name="content" />
    </div>

    <ul v-if="hasPositions" class="ldd-work-card__positions">
        <li v-for="position in positions" :key="position.id" class="ldd-work-card__position" :class="{ 'is--selected': isPicked(position.id) }" @click.stop>
            <label v-if="selectable" class="ldd-work-card__check">
                <input type="checkbox" :checked="isPicked(position.id)" :disabled="!!position.disabled" :aria-label="$tc('ldd-design.workCard.select', 0, { number: position.label })" @change="togglePosition(position.id, $event.target.checked)" />
            </label>
            <span class="ldd-work-card__position-label">{{ position.label }}</span>
            <span v-if="position.quantity" class="ldd-work-card__quantity">{{ position.quantity }}</span>
            <span v-for="flag in position.flags || []" :key="flag.key" class="ldd-work-card__flag"><ldd-chip :label="flag.label" :color="flag.color || 'c1'" /></span>
            <ldd-urgency-chip v-if="position.due || position.days" :due="position.due" :days="position.days" />
            <ldd-status v-if="position.status" :state="position.status.state" :label="position.status.label" />
            <ldd-work-card-actions
                v-if="position.nextStep"
                class="ldd-work-card__position-action"
                :next-step="position.nextStep"
                :busy="busy"
                @next="onNext(position, $event)"
                @substep="onSubstep(position, $event)"
            />
        </li>
    </ul>

    <div v-if="$slots.extra" class="ldd-work-card__extra" @click.stop><slot name="extra" /></div>

    <footer v-if="!dense || hasPositions" class="ldd-work-card__foot" @click.stop>
        <slot name="footer"><span /></slot>
        <ldd-work-card-actions :actions="actions" :next-step="hasPositions ? null : nextStep" :busy="busy" @action="onAction" @next="onNext(null, $event)" @substep="onSubstep(null, $event)" />
    </footer>
</article>`,mixins:[Shopware.Mixin.getByName("ldd-design")],emits:["open","update:selected","update:selectedIds","next","substep","action"],props:{number:{type:String,required:!0},customer:{type:String,default:""},quantity:{type:[String,Number],default:""},due:{type:[String,Date],default:null},days:{type:[Number,String],default:null},status:{type:Object,default:null},flags:{type:Array,default:()=>[]},selectable:{type:Boolean,default:!1},selected:{type:Boolean,default:!1},selectedIds:{type:Array,default:()=>[]},dense:{type:Boolean,default:!1},positions:{type:Array,default:()=>[]},nextStep:{type:Object,default:null},actions:{type:Array,default:()=>[]},busy:{type:Boolean,default:!1},to:{type:[String,Object],default:null},openable:{type:Boolean,default:!1}},computed:{hasPositions(){return this.positions.length>0},clickable(){return!!this.to||this.openable}},methods:{isPicked(e){return this.selectedIds.includes(e)},togglePosition(e,t){const s=this.selectedIds.filter(l=>l!==e);this.$emit("update:selectedIds",t?[...s,e]:s)},open(){this.to&&this.$router.push(this.to),this.$emit("open")},onCardClick(e){!this.clickable||e.target.closest('button, a, input, label, [role="menu"]')||this.open()},onNext(e,t){this.$emit("next",{position:e,...t})},onSubstep(e,t){this.$emit("substep",{position:e,key:t})},onAction(e){this.$emit("action",{key:e})}}};export{a as default};
