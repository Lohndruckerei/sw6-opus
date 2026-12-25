const s={template:`
<div v-if="items.length || nextStep || showBox" class="ldd-work-card-actions">
    <ldd-position-tools
        v-if="showBox"
        :move="move"
        :move-button="moveButton"
        :return-button="returnButton"
        :move-in="moveIn"
        :busy="busy"
        @moved="$emit('moved', $event)"
    >
        <template v-if="nextStep" #next>
            <ldd-next-step v-bind="nextStep" truncate :busy="busy" @next="$emit('next', $event)" @substep="$emit('substep', $event)" />
        </template>
    </ldd-position-tools>
    <ldd-next-step
        v-else-if="nextStep"
        v-bind="nextStep"
        truncate
        :busy="busy"
        @next="$emit('next', $event)"
        @substep="$emit('substep', $event)"
    />
    <div v-if="showBox && !items.length" class="ldd-work-card-actions__more is--empty" aria-hidden="true">
        <mt-button size="small" variant="secondary" class="is--icon" disabled tabindex="-1"><mt-icon name="regular-ellipsis-h" size="12px" /></mt-button>
    </div>
    <div v-if="items.length" class="ldd-work-card-actions__more">
        <mt-button
            size="small"
            variant="secondary"
            class="is--icon"
            aria-haspopup="menu"
            :aria-expanded="open ? 'true' : 'false'"
            :aria-label="$tc('ldd-design.stationActions.more')"
            :disabled="busy"
            v-tooltip="$tc('ldd-design.stationActions.more')"
            @click.stop="open = !open"
        >
            <mt-icon name="regular-ellipsis-h" size="12px" />
        </mt-button>
        <div v-if="open" class="ldd-work-card-actions__menu" role="menu">
            <button
                v-for="item in items"
                :key="item.key"
                type="button"
                role="menuitem"
                class="ldd-work-card-actions__item"
                :disabled="!!item.disabled"
                :title="item.tooltip || null"
                @click.stop="pick(item)"
            >{{ item.text }}</button>
        </div>
    </div>
</div>`,emits:["action","next","substep","moved"],props:{actions:{type:Array,default:()=>[]},nextStep:{type:Object,default:null},move:{type:Object,default:null},moveButton:{type:Object,default:null},returnButton:{type:Object,default:null},moveIn:{type:Object,default:null},busy:{type:Boolean,default:!1}},data(){return{open:!1}},computed:{showBox(){var n;return!!this.move&&(((n=Shopware.Service("acl"))==null?void 0:n.can("ld_ordo.move"))??!0)||!!(this.moveButton||this.returnButton||this.moveIn)},items(){const o=["back","problem","followup","reroute","move","skip","hold","resume"],n=e=>{const t=o.indexOf(e.key);return t===-1?o.length:t};return this.actions.filter(e=>!this.showBox||!["back","move","reroute","return"].includes(e.key)).map((e,t)=>({item:e,position:t})).sort((e,t)=>n(e.item)-n(t.item)||e.position-t.position).map(({item:e})=>({...e,text:e.label||(o.includes(e.key)?this.$tc(`ldd-design.stationActions.${e.key}`):e.key)}))}},created(){document.addEventListener("click",this.close)},beforeUnmount(){document.removeEventListener("click",this.close)},methods:{close(){this.open=!1},pick(o){this.open=!1,this.$emit("action",o.key)}}};export{s as default};
