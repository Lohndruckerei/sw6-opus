import{b as m}from"./widget-4zIb5M_j.js";import"./format-CI0EC6MI.js";const h=250,f=5,w=10,u=70,v=12e3,b="button, input, textarea, select, a, label",x={template:`
<div ref="root" class="ldd-widget-groups" :class="{ 'is--moving': !!dragId }">
    <div v-if="editing && isFree && groups.length" class="ldd-widget-groups__tools">
        <mt-button variant="secondary" size="small" @click="byGroup">
            <mt-icon name="regular-bars-s" size="12px" />
            {{ $tc('ldd-design.widget.byWorkspace') }}
        </mt-button>
    </div>
    <section v-for="(block, blockIndex) in blocks" :key="block.key" class="ldd-widget-groups__block">
        <h2 v-if="block.group" class="ldd-widget-groups__title">
            <mt-icon v-if="block.group.icon" :name="block.group.icon" size="16px" />
            {{ block.group.title }}
        </h2>
        <div class="ldd-widget-grid" :class="{ 'is--editing': editing, 'is--flexible': flexible }" role="list" :data-block="block.key" :aria-label="block.group ? block.group.title : null">
            <div
                v-for="item in block.items"
                :key="item.id"
                class="ldd-widget-grid__cell"
                :class="['is--' + size(item), {
                    'is--lifted': dragId === item.id,
                    'is--before': over && over.id === item.id && !over.after,
                    'is--after': over && over.id === item.id && over.after,
                    'is--required': isFixed(item),
                    'has--origin': origin(item),
                }]"
                role="listitem"
                :data-id="item.id"
                @pointerdown="onPointerDown($event, item)"
            >
                <button
                    v-if="canDrag(item)"
                    type="button"
                    class="ldd-widget-grid__grip"
                    :aria-label="$tc('ldd-design.widget.moveHelp')"
                    :title="$tc('ldd-design.widget.moveHelp')"
                    @keydown="onKey($event, item)"
                    @click.stop.prevent
                    @contextmenu.prevent
                ><mt-icon name="regular-grip-vertical-s" size="12px" /></button>
                <slot name="item" :item="item" :index="ordered.indexOf(item)" />
                <span v-if="origin(item)" class="ldd-widget-grid__origin">{{ origin(item) }}</span>
            </div>
            <slot v-if="blockIndex === blocks.length - 1" name="after" />
        </div>
    </section>
    <p v-if="over && over.frees" class="ldd-widget-groups__note is--hint">{{ $tc('ldd-design.widget.freeHint') }}</p>
    <p v-else-if="undo" class="ldd-widget-groups__note">
        <span>{{ undo.text }}</span>
        <button type="button" @click="revert">{{ $tc('ldd-design.widget.undo') }}</button>
    </p>
    <p class="ldd-widget-grid__live" aria-live="polite">{{ live }}</p>
</div>`,emits:["update:items","update:arrangement","move","drag-start","drag-end"],props:{items:{type:Array,required:!0},editing:{type:Boolean,required:!1,default:!1},groups:{type:Array,required:!1,default:()=>[]},arrangement:{type:String,required:!1,default:null,validator:e=>e===null||["grouped","free"].includes(e)}},data(){return{dragId:null,over:null,undo:null,live:""}},computed:{flexible(){return this.arrangement!==null},isFree(){return this.arrangement==="free"},blocks(){const e=i=>[...i.filter(r=>this.isFixed(r)),...i.filter(r=>!this.isFixed(r))];if(!this.groups.length||this.isFree)return[{key:"all",group:null,items:e(this.items)}];const t=new Set(this.groups.map(i=>i.id)),n=this.items.filter(i=>!t.has(i.group)),s=[{key:"top",group:null,items:e(n.filter(i=>i.required))},...this.groups.map(i=>({key:`g:${i.id}`,group:i,items:e(this.items.filter(r=>r.group===i.id))})),{key:"rest",group:null,items:n.filter(i=>!i.required)}].filter(i=>i.items.length);return s.length?s:[{key:"rest",group:null,items:[]}]},ordered(){return this.blocks.flatMap(e=>e.items)}},beforeUnmount(){this.endDrag(),window.clearTimeout(this.undoTimer)},methods:{size(e){return m(e.size)},isFixed(e){return!!e.required&&!(this.flexible&&e.movable)},canDrag(e){return(this.editing||this.flexible)&&!this.isFixed(e)},origin(e){var t;return this.isFree&&((t=this.groups.find(n=>n.id===e.group))==null?void 0:t.title)||""},blockOf(e){return this.blocks.find(t=>t.items.includes(e))},mayDrop(e,t){return!!e&&!!t&&e!==t&&!this.isFixed(e)&&!this.isFixed(t)&&(this.flexible||this.blockOf(e)===this.blockOf(t))},onPointerDown(e,t){if(e.button!==0||!e.isPrimary||!this.canDrag(t))return;const n=e.target.closest(".ldd-widget-grid__grip"),s=e.pointerType==="mouse";if(!n&&(!s||!this.editing||e.target.closest(b)))return;this.endDrag(),s&&e.preventDefault();const i={id:t.id,pointer:e.pointerId,x:e.clientX,y:e.clientY,px:e.clientX,py:e.clientY,mouse:s,active:!1};i.move=r=>this.onPointerMove(r),i.up=r=>this.onPointerUp(r),i.cancel=()=>this.endDrag(),i.key=r=>{r.key==="Escape"&&(r.preventDefault(),r.stopPropagation(),this.endDrag())},i.touch=r=>{i.active&&r.preventDefault()},window.addEventListener("pointermove",i.move),window.addEventListener("pointerup",i.up),window.addEventListener("pointercancel",i.cancel),window.addEventListener("blur",i.cancel),window.addEventListener("keydown",i.key,!0),window.addEventListener("touchmove",i.touch,{passive:!1}),this.press=i,s||(i.hold=window.setTimeout(()=>this.startDrag(),h))},startDrag(){var s,i;const e=this.press;if(!e)return;e.active=!0,this.dragId=e.id,this.undo=null,this.$emit("drag-start",e.id),e.mouse||(i=(s=window.navigator).vibrate)==null||i.call(s,15);const t=this.scroller(),n=()=>{if(this.press!==e)return;const r=t===document.scrollingElement?{top:0,bottom:window.innerHeight}:t.getBoundingClientRect(),o=e.py<r.top+u?-12:e.py>r.bottom-u?12:0;o&&(t.scrollTop+=o,this.aim(e.px,e.py)),e.frame=window.requestAnimationFrame(n)};e.frame=window.requestAnimationFrame(n)},scroller(){var t;let e=(t=this.$refs.root)==null?void 0:t.parentElement;for(;e;){if(e.scrollHeight>e.clientHeight+1&&/auto|scroll/.test(window.getComputedStyle(e).overflowY))return e;e=e.parentElement}return document.scrollingElement},onPointerMove(e){const t=this.press;if(!(!t||e.pointerId!==t.pointer)){if(t.px=e.clientX,t.py=e.clientY,!t.active){const n=Math.hypot(e.clientX-t.x,e.clientY-t.y);t.mouse&&n>f?this.startDrag():!t.mouse&&n>w&&this.endDrag();return}e.preventDefault(),this.aim(e.clientX,e.clientY)}},aim(e,t){var l,a;const n=this.ordered.find(d=>d.id===this.dragId),s=document.elementFromPoint(e,t);if(!n||!s||!this.$refs.root.contains(s)){this.over=null;return}const i=s.closest(".ldd-widget-grid__cell");let r=null,o=!1;if(i)r=this.ordered.find(d=>d.id===i.dataset.id),o=this.ordered.indexOf(n)<this.ordered.indexOf(r);else{const d=s.closest(".ldd-widget-groups__block"),p=(l=d==null?void 0:d.querySelector(".ldd-widget-grid"))==null?void 0:l.dataset.block,c=((a=this.blocks.find(g=>g.key===p))==null?void 0:a.items)||[];r=c[c.length-1]||null,o=!0,r===n&&(r=null)}if(!this.mayDrop(n,r)){this.over=null;return}this.over={id:r.id,after:o,frees:!this.isFree&&this.groups.length>0&&this.blockOf(n)!==this.blockOf(r)}},onPointerUp(e){const t=this.press;if(!t||e.pointerId!==t.pointer)return;const{active:n,id:s}=t;n&&this.aim(e.clientX,e.clientY);const i=this.over;if(this.endDrag(),!n)return;const r=o=>{o.preventDefault(),o.stopPropagation()};window.addEventListener("click",r,!0),window.setTimeout(()=>window.removeEventListener("click",r,!0),0),i&&this.place(s,i.id,i.after)},endDrag(){const e=this.press;this.press=null,this.dragId=null,this.over=null,e&&(window.clearTimeout(e.hold),window.cancelAnimationFrame(e.frame),window.removeEventListener("pointermove",e.move),window.removeEventListener("pointerup",e.up),window.removeEventListener("pointercancel",e.cancel),window.removeEventListener("blur",e.cancel),window.removeEventListener("keydown",e.key,!0),window.removeEventListener("touchmove",e.touch),e.active&&this.$emit("drag-end",e.id))},onKey(e,t){const n={ArrowLeft:-1,ArrowUp:-1,ArrowRight:1,ArrowDown:1}[e.key];if(!n)return;e.preventDefault();const s=this.ordered[this.ordered.indexOf(t)+n];this.mayDrop(t,s)&&(this.place(t.id,s.id,n>0),this.$nextTick(()=>{var i,r;(r=(i=[...this.$refs.root.querySelectorAll(".ldd-widget-grid__cell")].find(o=>o.dataset.id===t.id))==null?void 0:i.querySelector(".ldd-widget-grid__grip"))==null||r.focus()}))},place(e,t,n){const s=this.ordered.find(d=>d.id===e),i=this.ordered.find(d=>d.id===t);if(!this.mayDrop(s,i))return;const r=this.ordered.indexOf(s),o=this.ordered.filter(d=>d!==s),l=o.indexOf(i)+(n?1:0);o.splice(l,0,s);const a=this.flexible&&!this.isFree&&this.groups.length>0&&this.blockOf(s)!==this.blockOf(i);!a&&l===r||(this.live=this.$t("ldd-design.widget.moved",{position:l+1,total:o.length}),this.flexible&&this.remember(this.$tc(`ldd-design.widget.${a?"nowFree":"boxMoved"}`)),this.$emit("move",{id:e,from:r,to:l}),a&&this.$emit("update:arrangement","free"),this.$emit("update:items",o))},byGroup(){this.remember(this.$tc("ldd-design.widget.sorted")),this.live=this.undo.text,this.$emit("update:arrangement","grouped"),this.$emit("update:items",[...this.ordered])},remember(e){window.clearTimeout(this.undoTimer),this.undo={text:e,ids:this.ordered.map(t=>t.id),arrangement:this.arrangement},this.undoTimer=window.setTimeout(()=>{this.undo=null},v)},revert(){const e=this.undo;if(this.undo=null,!e)return;const t=new Map(this.items.map(s=>[s.id,s])),n=e.ids.map(s=>t.get(s)).filter(Boolean);n.push(...this.items.filter(s=>!e.ids.includes(s.id))),this.live=this.$tc("ldd-design.widget.undone"),e.arrangement!==this.arrangement&&this.$emit("update:arrangement",e.arrangement),this.$emit("update:items",n)}}};export{x as default};
