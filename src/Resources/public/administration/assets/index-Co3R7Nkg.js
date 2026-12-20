const n={template:`
<div v-if="actions.length || nextStep" class="ldd-work-card-actions">
    <div v-if="actions.length" class="ldd-work-card-actions__more">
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
    <ldd-next-step
        v-if="nextStep"
        v-bind="nextStep"
        compact
        :busy="busy"
        @next="$emit('next', $event)"
        @substep="$emit('substep', $event)"
    />
</div>`,emits:["action","next","substep"],props:{actions:{type:Array,default:()=>[]},nextStep:{type:Object,default:null},busy:{type:Boolean,default:!1}},data(){return{open:!1}},computed:{items(){const i=["back","problem","followup","reroute","move","skip","hold","resume"],s=e=>{const t=i.indexOf(e.key);return t===-1?i.length:t};return this.actions.map((e,t)=>({item:e,position:t})).sort((e,t)=>s(e.item)-s(t.item)||e.position-t.position).map(({item:e})=>({...e,text:e.label||(i.includes(e.key)?this.$tc(`ldd-design.stationActions.${e.key}`):e.key)}))}},created(){document.addEventListener("click",this.close)},beforeUnmount(){document.removeEventListener("click",this.close)},methods:{close(){this.open=!1},pick(i){this.open=!1,this.$emit("action",i.key)}}};export{n as default};
