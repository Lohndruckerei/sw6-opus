const s={mapped:"ok",auto:"ok",ignored:"off",unmapped:"warn"},r={template:`
<div class="lu-order-map">
    <p class="lu-order-map__title">
        <strong>{{ $tc('ld-opus.setup.act.map.title') }}</strong>
        <span class="ldd-muted"> · {{ $tc('ld-opus.setup.act.map.intro') }}</span>
    </p>

    <div v-for="(row, index) in rows" :key="row.uid" class="lu-order-map__row">
        <mt-select v-if="fromOptions.length" :model-value="row.from" :label="$tc('ld-opus.setup.act.map.from')"
            :help-text="$tc('ld-opus.setup.act.map.fromHelp')" :options="fromOptionsFor(row)" :error="err(row)" :disabled="disabled"
            @update:model-value="row.from = $event || ''; sync()" />
        <mt-text-field v-else :model-value="row.from" :label="$tc('ld-opus.setup.act.map.from')" :help-text="$tc('ld-opus.setup.act.map.fromHelp')"
            :maxlength="100" :error="err(row)" :disabled="disabled" @update:model-value="row.from = $event.trim(); sync()" />
        <lu-setting-value v-if="!row.ignore" :model-value="row.value" :setting-type="settingType"
            :label="$tc('ld-opus.setup.act.map.to')" :help-text="$tc('ld-opus.setup.act.map.toHelp')" :disabled="disabled"
            @update:model-value="row.value = $event; sync()" />
        <p v-else class="ldd-muted lu-order-map__ignored">{{ $tc('ld-opus.setup.act.map.ignoredText') }}</p>
        <mt-checkbox :checked="row.ignore" :label="$tc('ld-opus.setup.act.map.ignore')" :help-text="$tc('ld-opus.setup.act.map.ignoreHelp')"
            :disabled="disabled" @update:checked="row.ignore = $event; sync()" />
        <button v-if="!disabled" type="button" class="lu-cond__remove" :aria-label="$tc('ld-opus.setup.act.map.remove')" @click="removeRow(index)">
            <mt-icon name="regular-trash" size="14px" />
        </button>
        <p v-if="incomplete(row)" class="lu-order-map__incomplete">
            <mt-icon name="regular-exclamation-triangle" size="12px" /> {{ $tc('ld-opus.setup.act.map.incomplete') }}
        </p>
        <p v-else-if="duplicates.has(row.from)" class="lu-order-map__incomplete">
            <mt-icon name="regular-exclamation-triangle" size="12px" />
            {{ $tc(isLastOf(row, index) ? 'ld-opus.setup.act.map.duplicateLast' : 'ld-opus.setup.act.map.duplicate', 0, { value: fromLabel(row.from) }) }}
        </p>
    </div>

    <mt-button v-if="!disabled" variant="secondary" size="small" @click="addRow('')">
        <mt-icon name="regular-plus-circle" size="14px" /> {{ $tc('ld-opus.setup.act.map.add') }}
    </mt-button>

    <details v-if="preview.length" class="lu-order-map__preview" :open="unmappedCount > 0">
        <summary>
            {{ $tc('ld-opus.setup.act.map.preview', preview.length, { n: preview.length }) }}
            <ldd-status v-if="unmappedCount" state="warn" :label="$tc('ld-opus.setup.act.map.unmappedCount', unmappedCount, { n: unmappedCount })" />
        </summary>
        <p class="ldd-muted">{{ $tc('ld-opus.setup.act.map.previewHelp') }}</p>
        <ul>
            <li v-for="entry in preview" :key="entry.key">
                <ldd-status :state="design(entry.result)" :label="$tc('ld-opus.setup.act.map.results.' + entry.result)" />
                <span>{{ entry.label }} <code class="ldd-muted">{{ entry.key }}</code></span>
                <template v-if="entry.valueLabel"> → <strong>{{ entry.valueLabel }}</strong></template>
                <a v-if="entry.result === 'unmapped' && !disabled" href="#" @click.prevent="addRow(entry.key)">{{ $tc('ld-opus.setup.act.map.mapIt') }}</a>
            </li>
        </ul>
    </details>
</div>`,props:{action:{type:Object,required:!0},settingType:{type:Object,required:!0},vocabulary:{type:Object,default:()=>({material:[],options:[]})},errors:{type:Object,default:()=>({})},path:{type:String,required:!0},disabled:{type:Boolean,default:!1}},data(){return{rows:[],uid:0}},computed:{known(){const e=this.action.source||{};if(e.type==="material")return(this.vocabulary.material||[]).map(l=>({key:l.key,label:l.label}));const t=(this.vocabulary.options||[]).find(l=>l.group===e.group);return t?t.values.map(l=>({key:l.key,label:l.label})):[]},fromOptions(){return this.known.map(e=>({value:e.key,label:`${e.label} (${e.key})`}))},preview(){const e=this.action.map||{};return this.known.map(t=>{if(Object.prototype.hasOwnProperty.call(e,t.key))return e[t.key]===null?{...t,result:"ignored",valueLabel:null}:{...t,result:"mapped",valueLabel:this.valueLabel(e[t.key])};const l=this.automatic(t);return l===null?{...t,result:"unmapped",valueLabel:null}:{...t,result:"auto",valueLabel:l}})},duplicates(){const e=new Set,t=new Set;return this.rows.filter(l=>!this.incomplete(l)).forEach(l=>e.has(l.from)?t.add(l.from):e.add(l.from)),t},unmappedCount(){return this.preview.filter(e=>e.result==="unmapped").length}},watch:{action:{immediate:!0,handler(){this.rows=Object.entries(this.action.map||{}).map(([e,t])=>this.row(e,t))}}},methods:{row(e,t){return this.uid+=1,{uid:this.uid,from:e,value:t??null,ignore:t===null}},addRow(e){this.rows.push(this.row(e,void 0)),this.sync()},removeRow(e){this.rows.splice(e,1),this.sync()},incomplete(e){return!e.from||!e.ignore&&(e.value===null||e.value===void 0)},sync(){const e={};this.rows.filter(t=>!this.incomplete(t)).forEach(t=>{e[t.from]=t.ignore?null:t.value}),Object.keys(e).length?this.action.map=e:delete this.action.map},isLastOf(e,t){return!this.rows.slice(t+1).some(l=>!this.incomplete(l)&&l.from===e.from)},fromLabel(e){const t=this.known.find(l=>l.key===e);return t?`${t.label} (${e})`:e},fromOptionsFor(e){return!e.from||this.fromOptions.some(t=>t.value===e.from)?this.fromOptions:[{value:e.from,label:e.from},...this.fromOptions]},automatic(e){const t=this.settingType.kind;if(t==="select"){const l=(this.settingType.options||[]).find(a=>a.key===e.key);return l?l.label:null}return t==="text"?e.label||e.key:null},valueLabel(e){var l;const t=this.settingType.kind;return t==="select"?((l=(this.settingType.options||[]).find(a=>a.key===e))==null?void 0:l.label)||e:t==="bool"?this.$tc(e?"ld-opus.setup.settingValue.yes":"ld-opus.setup.settingValue.no"):t==="number"&&this.settingType.unit?`${e} ${this.settingType.unit}`:String(e)},err(e){const t=e.from?this.errors[`${this.path}/map/${e.from}`]:null;return t?{detail:t}:null},design(e){return s[e]||"off"}}};export{r as default};
