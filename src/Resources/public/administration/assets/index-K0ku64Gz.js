const s={template:`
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
        <template v-for="flag in flags" :key="flag.key">
            <button v-if="flag.title" type="button" class="ldd-work-card__flag" :aria-expanded="openFlag === flag.key ? 'true' : 'false'" :aria-label="flag.label + ': ' + flag.title" @click.stop="toggleFlag(flag.key)" @keydown.esc.stop="openFlag = null" @blur="openFlag = null">
                <ldd-chip :label="flag.label" :color="flag.color || 'c1'" :icon="flag.icon || null" :title="flag.title" />
                <span v-if="openFlag === flag.key" class="ldd-work-card__tip" role="tooltip">{{ flag.title }}</span>
            </button>
            <span v-else class="ldd-work-card__flag"><ldd-chip :label="flag.label" :color="flag.color || 'c1'" :icon="flag.icon || null" /></span>
        </template>
        <span class="ldd-work-card__meta">
            <ldd-urgency-chip v-if="due || days" :due="due" :days="days" />
            <ldd-status v-if="status" :state="status.state" :label="status.label" />
            <slot name="chips" />
        </span>
        <div v-if="dense && !hasPositions" class="ldd-work-card__foot is--inline" @click.stop>
            <slot name="footer"><span /></slot>
            <ldd-work-card-actions :actions="actions" :next-step="nextStep" :move="move" :move-button="moveButton" :return-button="returnButton" :move-in="moveIn" :busy="busy" @action="onAction" @next="onNext(null, $event)" @substep="onSubstep(null, $event)" @moved="$emit('moved', $event)" />
        </div>
    </header>

    <ldd-move-note v-if="moveIn && !hasPositions" :move-in="moveIn" @changed="$emit('moved', $event)" />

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
            <template v-for="flag in position.flags || []" :key="flag.key">
                <button v-if="flag.title" type="button" class="ldd-work-card__flag" :aria-expanded="openFlag === position.id + flag.key ? 'true' : 'false'" :aria-label="flag.label + ': ' + flag.title" @click.stop="toggleFlag(position.id + flag.key)" @keydown.esc.stop="openFlag = null" @blur="openFlag = null">
                    <ldd-chip :label="flag.label" :color="flag.color || 'c1'" :icon="flag.icon || null" :title="flag.title" />
                    <span v-if="openFlag === position.id + flag.key" class="ldd-work-card__tip" role="tooltip">{{ flag.title }}</span>
                </button>
                <span v-else class="ldd-work-card__flag"><ldd-chip :label="flag.label" :color="flag.color || 'c1'" :icon="flag.icon || null" /></span>
            </template>
            <ldd-move-note v-if="position.moveIn" :move-in="position.moveIn" @changed="$emit('moved', $event)" />
            <ldd-urgency-chip v-if="position.due || position.days" :due="position.due" :days="position.days" />
            <ldd-status v-if="position.status" :state="position.status.state" :label="position.status.label" />
            <ldd-work-card-actions
                v-if="position.nextStep || position.move || position.moveButton || position.returnButton || position.moveIn"
                class="ldd-work-card__position-action"
                :next-step="position.nextStep || null"
                :move="position.move || null"
                :move-button="position.moveButton || null"
                :return-button="position.returnButton || null"
                :move-in="position.moveIn || null"
                :busy="busy"
                @moved="$emit('moved', $event)"
                @next="onNext(position, $event)"
                @substep="onSubstep(position, $event)"
            />
        </li>
    </ul>

    <div v-if="$slots.extra" class="ldd-work-card__extra" @click.stop><slot name="extra" /></div>

    <footer v-if="!dense || hasPositions" class="ldd-work-card__foot" @click.stop>
        <slot name="footer"><span /></slot>
        <ldd-work-card-actions :actions="actions" :next-step="hasPositions ? null : nextStep" :move="hasPositions ? null : move" :move-button="hasPositions ? null : moveButton" :return-button="hasPositions ? null : returnButton" :move-in="hasPositions ? null : moveIn" :busy="busy" @action="onAction" @next="onNext(null, $event)" @substep="onSubstep(null, $event)" @moved="$emit('moved', $event)" />
    </footer>
</article>`,mixins:[Shopware.Mixin.getByName("ldd-design")],emits:["open","update:selected","update:selectedIds","next","substep","action","moved"],props:{number:{type:String,required:!0},customer:{type:String,default:""},quantity:{type:[String,Number],default:""},due:{type:[String,Date],default:null},days:{type:[Number,String],default:null},status:{type:Object,default:null},flags:{type:Array,default:()=>[]},selectable:{type:Boolean,default:!1},selected:{type:Boolean,default:!1},selectedIds:{type:Array,default:()=>[]},dense:{type:Boolean,default:!1},positions:{type:Array,default:()=>[]},nextStep:{type:Object,default:null},actions:{type:Array,default:()=>[]},move:{type:Object,default:null},moveButton:{type:Object,default:null},returnButton:{type:Object,default:null},moveIn:{type:Object,default:null},busy:{type:Boolean,default:!1},to:{type:[String,Object],default:null},openable:{type:Boolean,default:!1}},data(){return{openFlag:null}},computed:{hasPositions(){return this.positions.length>0},clickable(){return!!this.to||this.openable}},methods:{toggleFlag(e){this.openFlag=this.openFlag===e?null:e},isPicked(e){return this.selectedIds.includes(e)},togglePosition(e,t){const l=this.selectedIds.filter(o=>o!==e);this.$emit("update:selectedIds",t?[...l,e]:l)},open(){this.to&&this.$router.push(this.to),this.$emit("open")},onCardClick(e){!this.clickable||e.target.closest('button, a, input, label, [role="menu"]')||this.open()},onNext(e,t){this.$emit("next",{position:e,...t})},onSubstep(e,t){this.$emit("substep",{position:e,key:t})},onAction(e){this.$emit("action",{key:e})}}};export{s as default};
