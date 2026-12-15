import{f as c}from"./format-CI0EC6MI.js";const o=12,i="ld-opus.checklist.";function u(e){try{window.sessionStorage.removeItem(i+e)}catch{}}const d={template:`
<div class="lu-checklist" :class="'lu-checklist--' + mode">
    <p v-if="mode === 'check'" class="ldd-muted lu-checklist__intro">
        {{ $tc(checklist.required ? 'ld-opus.checklist.introRequired' : 'ld-opus.checklist.introOptional') }}
    </p>
    <p v-else-if="mode === 'overview'" class="ldd-muted lu-checklist__intro">
        {{ $tc('ld-opus.checklist.introOverview') }}
    </p>
    <p v-else-if="checklist.checkedAt" class="ldd-muted lu-checklist__intro">
        {{ $tc('ld-opus.checklist.checkedBy', 0, { name: checklist.checkedBy ? checklist.checkedBy.name : '–', time: formatDateTime(checklist.checkedAt, { short: true }) }) }}
    </p>

    <template v-for="group in groups" :key="group.key">
        <div v-if="group.motifs" class="lu-checklist__motifs">
            <div class="lu-checklist__motifs-head">
                <strong>{{ $tc('ld-opus.checklist.motifs', group.items.length, { n: group.items.length, label: group.label }) }}</strong>
                <ldd-status v-if="mode === 'check'" :state="groupDone(group) ? 'ok' : 'off'"
                    :label="$tc('ld-opus.checklist.motifsChecked', 0, { done: groupCount(group), n: group.items.length })" />
                <mt-button v-if="mode === 'check' && !disabled" variant="secondary" size="small" @click="toggleGroup(group)">
                    <mt-icon :name="groupDone(group) ? 'regular-times-s' : 'regular-checkmark-s'" size="14px" />
                    {{ $tc(groupDone(group) ? 'ld-opus.checklist.uncheckAll' : 'ld-opus.checklist.checkAll') }}
                </mt-button>
            </div>
            <details v-if="group.items.length > collapseAt" class="lu-checklist__more">
                <summary>{{ $tc('ld-opus.checklist.showMotifs', group.items.length, { n: group.items.length }) }}</summary>
                <ul class="lu-checklist__list">
                    <li v-for="item in group.items" :key="item.key" class="lu-checklist__item" :class="itemClass(item)">
                        <lu-checklist-row :can-reroute="canReroute" :item="item" :mode="mode" :checked="isChecked(item)" :disabled="disabled"
                            @toggle="toggle(item, $event)" @deviate="$emit('deviate', [item.key])" @reroute="$emit('reroute', $event)" />
                    </li>
                </ul>
            </details>
            <ul v-else class="lu-checklist__list">
                <li v-for="item in group.items" :key="item.key" class="lu-checklist__item" :class="itemClass(item)">
                    <lu-checklist-row :can-reroute="canReroute" :item="item" :mode="mode" :checked="isChecked(item)" :disabled="disabled"
                        @toggle="toggle(item, $event)" @deviate="$emit('deviate', [item.key])" @reroute="$emit('reroute', $event)" />
                </li>
            </ul>
        </div>
        <ul v-else class="lu-checklist__list">
            <li class="lu-checklist__item" :class="itemClass(group.items[0])">
                <lu-checklist-row :can-reroute="canReroute" :item="group.items[0]" :mode="mode" :checked="isChecked(group.items[0])" :disabled="disabled"
                    @toggle="toggle(group.items[0], $event)" @deviate="$emit('deviate', [group.items[0].key])" @reroute="$emit('reroute', $event)" />
            </li>
        </ul>
    </template>

    <p v-if="mode === 'check' && checklist.required && missing" class="lu-checklist__missing">
        <mt-icon name="regular-info-circle" size="12px" />
        {{ $tc('ld-opus.checklist.missing', missing, { n: missing }) }}
    </p>
</div>`,emits:["update:modelValue","deviate","reroute"],props:{checklist:{type:Object,required:!0},mode:{type:String,default:"check"},modelValue:{type:Array,default:()=>[]},stepId:{type:String,default:null},disabled:{type:Boolean,default:!1},canReroute:{type:Boolean,default:!0}},data(){return{collapseAt:o}},computed:{groups(){const e=[];return this.checklist.items.forEach(t=>{const s=e[e.length-1];t.motif&&(s!=null&&s.motifs)&&s.itemKey===t.itemKey?s.items.push(t):t.motif?e.push({key:`m:${t.itemKey}`,itemKey:t.itemKey,motifs:!0,label:this.groupLabel(t),items:[t]}):e.push({key:t.key,motifs:!1,items:[t]})}),e},missing(){return this.checklist.items.filter(e=>!this.modelValue.includes(e.key)).length}},created(){if(this.mode==="check"&&this.stepId&&!this.modelValue.length){const e=this.readDraft();e.length&&this.$emit("update:modelValue",e)}},methods:{formatDateTime:c,groupLabel(){return this.$tc("ld-opus.checklist.quantity")},isChecked(e){return this.modelValue.includes(e.key)},itemClass(e){return this.mode==="check"?{"is--checked":this.isChecked(e)}:{"is--ok":e.ok===!0,"is--failed":e.ok===!1}},groupCount(e){return e.items.filter(t=>this.isChecked(t)).length},groupDone(e){return this.groupCount(e)===e.items.length},toggle(e,t){const s=new Set(this.modelValue);t?s.add(e.key):s.delete(e.key),this.update([...s])},toggleGroup(e){const t=new Set(this.modelValue),s=this.groupDone(e);e.items.forEach(l=>s?t.delete(l.key):t.add(l.key)),this.update([...t])},update(e){this.$emit("update:modelValue",e),this.writeDraft(e)},readDraft(){try{const e=JSON.parse(window.sessionStorage.getItem(i+this.stepId)||"[]"),t=new Set(this.checklist.items.map(s=>s.key));return Array.isArray(e)?e.filter(s=>t.has(s)):[]}catch{return[]}},writeDraft(e){if(this.stepId)try{window.sessionStorage.setItem(i+this.stepId,JSON.stringify(e))}catch{}}}};export{u as clearChecklistDraft,d as default};
