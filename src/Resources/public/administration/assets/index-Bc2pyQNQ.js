const u={template:`
<section class="ldd-work-list" :class="lddDesignClass" :aria-busy="loading ? 'true' : 'false'">
    <div v-if="selectable && items.length" class="ldd-work-list__bar" :class="{ 'is--active': selected.length > 0 }">
        <label class="ldd-work-list__all">
            <input type="checkbox" :checked="allSelected" :indeterminate.prop="someSelected" @change="toggleAll($event.target.checked)" />
            <span>{{ $tc('ldd-design.workList.selectAll') }}</span>
        </label>
        <template v-if="selected.length">
            <span class="ldd-work-list__count">{{ $tc('ldd-design.workList.selected', selected.length, { count: selected.length }) }}</span>
            <button type="button" class="ldd-work-list__clear" @click="$emit('update:selected', [])">{{ $tc('ldd-design.workList.clear') }}</button>
            <span class="ldd-work-list__spacer"></span>
            <ldd-position-tools v-if="bulkMove" :move="bulkMove.move" :move-button="bulkMove.button" :busy="loading" @moved="$emit('moved', $event)">
                <template v-if="bulk.text" #next>
                    <mt-button size="small" variant="primary" class="ldd-work-list__next" :disabled="loading" @click="$emit('next-all', selected)">
                        <mt-icon :name="bulk.final ? 'regular-checkmark' : 'regular-long-arrow-right'" size="12px" />
                        {{ bulk.text }}
                    </mt-button>
                </template>
            </ldd-position-tools>
            <mt-button v-else-if="bulk.text" size="small" variant="primary" class="ldd-work-list__next" :disabled="loading" @click="$emit('next-all', selected)">
                <mt-icon :name="bulk.final ? 'regular-checkmark' : 'regular-long-arrow-right'" size="12px" />
                {{ bulk.text }}
            </mt-button>
            <span v-if="!bulk.text && bulk.hint" class="ldd-work-list__hint" role="status">{{ bulk.hint }}</span>
            <span v-if="bulkMove && bulkMove.hint" class="ldd-work-list__hint" role="status">{{ bulkMove.hint }}</span>
            <slot name="bulk" />
        </template>
    </div>

    <ul v-if="items.length" class="ldd-work-list__items" @keydown.down.prevent="focusStep(1)" @keydown.up.prevent="focusStep(-1)" @keydown.space.self.prevent>
        <li v-for="item in items" :key="item[itemKey]" class="ldd-work-list__item">
            <slot name="card" :item="item" :selected="isSelected(item)" :toggle="(on) => toggle(item, on)" />
        </li>
    </ul>
    <div v-else-if="!loading" class="ldd-work-list__empty">
        <slot name="empty"><mt-empty-state :title="$tc('ldd-design.workList.emptyTitle')" :description="$tc('ldd-design.workList.emptyText')" icon="regular-checkmark-circle" /></slot>
    </div>

    <footer v-if="total > items.length || pages > 1" class="ldd-work-list__pager">
        <span class="ldd-work-list__shown">{{ $tc('ldd-design.workList.shown', 0, { shown: items.length, total }) }}</span>
        <mt-button v-if="total > items.length" size="small" variant="secondary" :disabled="loading" @click="$emit('more')">{{ $tc('ldd-design.workList.more') }}</mt-button>
        <span v-if="pages > 1" class="ldd-work-list__pages">
            <mt-button size="small" variant="secondary" :disabled="loading || page <= 1" @click="$emit('page', page - 1)">{{ $tc('ldd-design.workList.prev') }}</mt-button>
            <span>{{ page }} / {{ pages }}</span>
            <mt-button size="small" variant="secondary" :disabled="loading || page >= pages" @click="$emit('page', page + 1)">{{ $tc('ldd-design.workList.next') }}</mt-button>
        </span>
    </footer>
</section>`,mixins:[Shopware.Mixin.getByName("ldd-design")],emits:["update:selected","next-all","page","more","moved"],props:{items:{type:Array,default:()=>[]},itemKey:{type:String,default:"id"},selectable:{type:Boolean,default:!1},selected:{type:Array,default:()=>[]},total:{type:Number,default:0},page:{type:Number,default:1},limit:{type:Number,default:25},loading:{type:Boolean,default:!1},nextLabel:{type:String,default:""},nextStepOf:{type:Function,default:null},move:{type:Object,default:null},toolsOf:{type:Function,default:null},selectionKeys:{type:Function,default:null}},computed:{bulkMove(){var c;if(!this.move||!(((c=Shopware.Service("acl"))==null?void 0:c.can("ld_ordo.move"))??!0))return null;const e=new Map(this.items.flatMap(i=>this.keysOf(i).map(o=>[o,i]))),s=this.selected.map(i=>{const o=e.get(i),r=o?this.toolsOf?this.toolsOf(o,i):this.entryOf(o,i):null;return{key:i,button:(r==null?void 0:r.moveButton)||null}}),t=s.filter(i=>{var o;return((o=i.button)==null?void 0:o.mode)!=="none"}),n=s.filter(i=>{var o;return((o=i.button)==null?void 0:o.mode)==="none"}),a=[...new Set(n.map(i=>i.button.reason).filter(Boolean))].join(" "),d=t.length&&t.every(i=>{var o;return((o=i.button)==null?void 0:o.mode)==="fetch"});let l=null;return t.length?d&&(l={mode:"fetch",text:t[0].button.text}):l={mode:"none",reason:a},{button:l,move:{...this.move,positionIds:this.move.positionIds||t.map(i=>i.key)},hint:n.length&&t.length?this.$tc("ldd-design.tools.partial",0,{ok:t.length,total:s.length,reasons:a}):""}},pages(){return this.limit>0?Math.ceil(this.total/this.limit):1},bulk(){const e=this.selected.length,s=l=>this.$tc("ldd-design.workList.nextAll",0,{station:l,count:e});if(!this.nextStepOf)return{text:this.nextLabel?s(this.nextLabel):""};const t=new Map(this.items.flatMap(l=>this.keysOf(l).map(c=>[c,l]))),n=this.selected.map(l=>t.has(l)?this.nextStepOf(t.get(l),l):null);if(!n.some(l=>l==null?void 0:l.next))return{};if(n.some(l=>!(l!=null&&l.next)))return{hint:this.$tc("ldd-design.workList.bulkMissing")};const{label:a,final:d}=n[0].next;return n.some(l=>l.next.label!==a||!!l.next.final!=!!d)?{hint:this.$tc("ldd-design.workList.bulkDiffers")}:n.some(l=>l.reasonRequired)?{hint:this.$tc("ldd-design.workList.bulkReason")}:d?{final:!0,text:this.$tc("ldd-design.workList.finishAll",0,{count:e})}:{text:s(a)}},keys(){return this.items.flatMap(e=>this.keysOf(e))},allSelected(){return this.keys.length>0&&this.keys.every(e=>this.selected.includes(e))},someSelected(){return!this.allSelected&&this.keys.some(e=>this.selected.includes(e))}},methods:{keysOf(e){return this.selectionKeys?this.selectionKeys(e):[e[this.itemKey]]},entryOf(e,s){return(e.positions||e.rows||[]).find(t=>t.id===s||t.positionId===s)||e},isSelected(e){const s=this.keysOf(e);return s.length>0&&s.every(t=>this.selected.includes(t))},toggle(e,s){const t=this.keysOf(e),n=this.selected.filter(a=>!t.includes(a));this.$emit("update:selected",s?[...n,...t]:n)},select(e,s=!0){const t=this.selected.filter(n=>n!==e);this.$emit("update:selected",s?[...t,e]:t)},toggleAll(e){const s=this.selected.filter(t=>!this.keys.includes(t));this.$emit("update:selected",e?[...s,...this.keys]:s)},focusStep(e){var n;const s=Array.from(this.$el.querySelectorAll(".ldd-work-card.is--clickable, .ldd-work-card[tabindex]")),t=s.indexOf(document.activeElement);(n=s[Math.min(s.length-1,Math.max(0,t+e))])==null||n.focus()}}};export{u as default};
