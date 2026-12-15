import{b as l}from"./widget-4zIb5M_j.js";import"./format-CI0EC6MI.js";const g={template:`
<div class="ldd-widget-grid" :class="{ 'is--editing': editing }" role="list">
    <div
        v-for="(item, index) in ordered"
        :key="item.id"
        class="ldd-widget-grid__cell"
        :class="['is--' + size(item), { 'is--drag': dragId === item.id, 'is--over': overId === item.id && dragId !== item.id, 'is--required': item.required }]"
        role="listitem"
        :draggable="editing && !item.required ? 'true' : 'false'"
        @dragstart="onDragStart($event, item)"
        @dragover="onDragOver($event, item)"
        @dragleave="onDragLeave(item)"
        @drop.prevent="onDrop(item)"
        @dragend="dragId = null; overId = null"
    >
        <button
            v-if="editing && !item.required"
            type="button"
            class="ldd-widget-grid__grip"
            :aria-label="$tc('ldd-design.widget.moveHelp')"
            v-tooltip="$tc('ldd-design.widget.moveHelp')"
            @keydown="onKey($event, item, index)"
        ><mt-icon name="regular-grip-vertical-s" size="12px" /></button>
        <slot name="item" :item="item" :index="index" />
    </div>
    <slot name="after" />
    <p class="ldd-widget-grid__live" aria-live="polite">{{ live }}</p>
</div>`,emits:["update:items","move"],props:{items:{type:Array,required:!0},editing:{type:Boolean,required:!1,default:!1}},data(){return{dragId:null,overId:null,live:""}},computed:{ordered(){return[...this.items.filter(e=>e.required),...this.items.filter(e=>!e.required)]},firstFree(){return this.ordered.findIndex(e=>!e.required)}},methods:{size(e){return l(e.size)},onDragStart(e,i){if(!this.editing||i.required){e.preventDefault();return}this.dragId=i.id,e.dataTransfer.effectAllowed="move",e.dataTransfer.setData("text/plain",i.id)},onDragOver(e,i){!this.dragId||i.required||(e.preventDefault(),e.dataTransfer.dropEffect="move",this.overId=i.id)},onDragLeave(e){this.overId===e.id&&(this.overId=null)},onDrop(e){const i=this.dragId;if(this.dragId=null,this.overId=null,!i||i===e.id||e.required)return;const t=this.ordered.findIndex(r=>r.id===i),d=this.ordered.findIndex(r=>r.id===e.id);this.moveTo(t,d)},onKey(e,i,t){const d={ArrowLeft:-1,ArrowUp:-1,ArrowRight:1,ArrowDown:1}[e.key];if(!d)return;e.preventDefault();const r=t+d;r<this.firstFree||r>=this.ordered.length||(this.moveTo(t,r),this.$nextTick(()=>{var s,o;(o=(s=this.$el.querySelectorAll(".ldd-widget-grid__cell")[r])==null?void 0:s.querySelector(".ldd-widget-grid__grip"))==null||o.focus()}))},moveTo(e,i){if(e<0||i<this.firstFree||e===i)return;const t=[...this.ordered],[d]=t.splice(e,1);t.splice(i,0,d),this.live=this.$t("ldd-design.widget.moved",{position:i+1,total:t.length}),this.$emit("move",{id:d.id,from:e,to:i}),this.$emit("update:items",t)}}};export{g as default};
