import{b as l}from"./widget-4zIb5M_j.js";import"./format-CI0EC6MI.js";const g={template:`
<div class="ldd-widget-groups">
    <section v-for="(block, blockIndex) in blocks" :key="block.key" class="ldd-widget-groups__block">
        <h2 v-if="block.group" class="ldd-widget-groups__title">
            <mt-icon v-if="block.group.icon" :name="block.group.icon" size="16px" />
            {{ block.group.title }}
        </h2>
        <div class="ldd-widget-grid" :class="{ 'is--editing': editing }" role="list" :aria-label="block.group ? block.group.title : null">
            <div
                v-for="item in block.items"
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
                    @keydown="onKey($event, item, ordered.indexOf(item))"
                ><mt-icon name="regular-grip-vertical-s" size="12px" /></button>
                <slot name="item" :item="item" :index="ordered.indexOf(item)" />
            </div>
            <slot v-if="blockIndex === blocks.length - 1" name="after" />
        </div>
    </section>
    <p class="ldd-widget-grid__live" aria-live="polite">{{ live }}</p>
</div>`,emits:["update:items","move"],props:{items:{type:Array,required:!0},editing:{type:Boolean,required:!1,default:!1},groups:{type:Array,required:!1,default:()=>[]}},data(){return{dragId:null,overId:null,live:""}},computed:{blocks(){const e=i=>[...i.filter(s=>s.required),...i.filter(s=>!s.required)];if(!this.groups.length)return[{key:"all",group:null,items:e(this.items)}];const t=new Set(this.groups.map(i=>i.id)),r=this.items.filter(i=>!t.has(i.group)),d=[{key:"top",group:null,items:r.filter(i=>i.required)},...this.groups.map(i=>({key:`g:${i.id}`,group:i,items:e(this.items.filter(s=>s.group===i.id))})),{key:"rest",group:null,items:r.filter(i=>!i.required)}].filter(i=>i.items.length);return d.length?d:[{key:"rest",group:null,items:[]}]},ordered(){return this.blocks.flatMap(e=>e.items)}},methods:{size(e){return l(e.size)},mayMove(e,t){const r=this.ordered[e],d=this.ordered[t];return!!r&&!!d&&e!==t&&!r.required&&!d.required&&this.blocks.some(i=>i.items.includes(r)&&i.items.includes(d))},onDragStart(e,t){if(!this.editing||t.required){e.preventDefault();return}this.dragId=t.id,e.dataTransfer.effectAllowed="move",e.dataTransfer.setData("text/plain",t.id)},onDragOver(e,t){const r=this.ordered.findIndex(d=>d.id===this.dragId);!this.dragId||this.dragId!==t.id&&!this.mayMove(r,this.ordered.indexOf(t))||(e.preventDefault(),e.dataTransfer.dropEffect="move",this.overId=t.id)},onDragLeave(e){this.overId===e.id&&(this.overId=null)},onDrop(e){const t=this.dragId;if(this.dragId=null,this.overId=null,!t||t===e.id||e.required)return;const r=this.ordered.findIndex(i=>i.id===t),d=this.ordered.findIndex(i=>i.id===e.id);this.moveTo(r,d)},onKey(e,t,r){const d={ArrowLeft:-1,ArrowUp:-1,ArrowRight:1,ArrowDown:1}[e.key];if(!d)return;e.preventDefault();const i=r+d;this.mayMove(r,i)&&(this.moveTo(r,i),this.$nextTick(()=>{var s,o;(o=(s=this.$el.querySelectorAll(".ldd-widget-grid__cell")[i])==null?void 0:s.querySelector(".ldd-widget-grid__grip"))==null||o.focus()}))},moveTo(e,t){if(!this.mayMove(e,t))return;const r=[...this.ordered],[d]=r.splice(e,1);r.splice(t,0,d),this.live=this.$t("ldd-design.widget.moved",{position:t+1,total:r.length}),this.$emit("move",{id:d.id,from:e,to:t}),this.$emit("update:items",r)}}};export{g as default};
