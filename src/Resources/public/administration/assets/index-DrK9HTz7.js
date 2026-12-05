const n=20,o=["quantity","material","setting","option","text"],r=/^[a-z][a-z0-9_]{0,31}$/,d=Symbol("fresh"),a=Symbol("manualKey");function p(e){const t=String(e||"").toLowerCase().replace(/ä/g,"ae").replace(/ö/g,"oe").replace(/ü/g,"ue").replace(/ß/g,"ss").replace(/[^a-z0-9]+/g,"_").replace(/^_+|_+$/g,"");return(/^[a-z]/.test(t)?t:`p_${t}`).slice(0,32).replace(/_+$/,"")||"pruefpunkt"}const u={template:`
<div class="lu-checklist-editor">
    <div v-for="(item, index) in items" :key="index" class="lu-action lu-checklist-editor__item">
        <span class="lu-action__pos">{{ index + 1 }}</span>
        <div class="lu-action__fields">
            <mt-select :model-value="item.type" :label="$tc('ld-opus.checklist.edit.type')" :help-text="$tc('ld-opus.checklist.edit.typeHelp')"
                :options="typeOptions" :error="err(index, 'type')" :disabled="disabled || !isNewItem(item)" @update:model-value="setType(item, $event)" />
            <mt-select v-if="item.type === 'setting'" :model-value="item.settingKey || ''" :label="$tc('ld-opus.checklist.edit.setting')"
                :help-text="$tc('ld-opus.checklist.edit.settingHelp')" :options="settingOptions(item)" :error="err(index, 'settingKey')" :disabled="disabled"
                @update:model-value="setSource(item, 'settingKey', $event)" />
            <mt-select v-if="item.type === 'option' && groupOptions(item).length" :model-value="item.group || ''" :label="$tc('ld-opus.checklist.edit.group')"
                :help-text="$tc('ld-opus.checklist.edit.groupHelp')" :options="groupOptions(item)" :error="err(index, 'group')" :disabled="disabled"
                @update:model-value="setSource(item, 'group', $event)" />
            <mt-text-field v-else-if="item.type === 'option'" :model-value="item.group || ''" :label="$tc('ld-opus.checklist.edit.group')"
                :help-text="$tc('ld-opus.checklist.edit.groupHelp')" :maxlength="100" :error="err(index, 'group')" :disabled="disabled"
                @update:model-value="setSource(item, 'group', $event.trim())" />
            <mt-text-field :model-value="item.key" :label="$tc('ld-opus.checklist.edit.key')" :help-text="$tc('ld-opus.checklist.edit.keyHelp')"
                :maxlength="32" :error="err(index, 'key') || keyError(item)" :disabled="disabled || !isNewItem(item)"
                @update:model-value="setKey(item, $event)" />

            <mt-text-field :model-value="text(item.label, 'de-DE')" :label="$tc(item.type === 'text' ? 'ld-opus.checklist.edit.textDe' : 'ld-opus.checklist.edit.labelDe')"
                :help-text="$tc(item.type === 'text' ? 'ld-opus.checklist.edit.textHelp' : 'ld-opus.checklist.edit.labelHelp')"
                :placeholder="item.type === 'text' ? '' : defaultLabel(item)" :maxlength="255" :error="err(index, 'label/de-DE') || err(index, 'label')"
                :required="item.type === 'text'" :disabled="disabled" @update:model-value="setText(item, 'label', 'de-DE', $event)" />
            <mt-text-field :model-value="text(item.label, 'en-GB')" :label="$tc('ld-opus.checklist.edit.labelEn')" :help-text="$tc('ld-opus.checklist.edit.labelEnHelp')"
                :maxlength="255" :error="err(index, 'label/en-GB')" :disabled="disabled || !text(item.label, 'de-DE')"
                @update:model-value="setText(item, 'label', 'en-GB', $event)" />

            <template v-if="item.type !== 'text' && item.type !== 'quantity'">
                <mt-text-field :model-value="text(item.emptyLabel, 'de-DE')" :label="$tc('ld-opus.checklist.edit.emptyDe')" :help-text="$tc('ld-opus.checklist.edit.emptyHelp')"
                    placeholder="–" :maxlength="255" :error="err(index, 'emptyLabel/de-DE') || err(index, 'emptyLabel')" :disabled="disabled || item.hideIfEmpty"
                    @update:model-value="setText(item, 'emptyLabel', 'de-DE', $event)" />
                <mt-text-field :model-value="text(item.emptyLabel, 'en-GB')" :label="$tc('ld-opus.checklist.edit.emptyEn')" :help-text="$tc('ld-opus.checklist.edit.labelEnHelp')"
                    :maxlength="255" :error="err(index, 'emptyLabel/en-GB')" :disabled="disabled || item.hideIfEmpty || !text(item.emptyLabel, 'de-DE')"
                    @update:model-value="setText(item, 'emptyLabel', 'en-GB', $event)" />
                <mt-checkbox :checked="!!item.hideIfEmpty" :label="$tc('ld-opus.checklist.edit.hideIfEmpty')" :help-text="$tc('ld-opus.checklist.edit.hideIfEmptyHelp')"
                    :disabled="disabled" @update:checked="item.hideIfEmpty = $event" />
            </template>

            <mt-select v-if="item.type !== 'text'" :model-value="item.rerouteProcessId || ''" :label="$tc('ld-opus.checklist.edit.reroute')"
                :help-text="$tc(item.type === 'setting' ? 'ld-opus.checklist.edit.rerouteHelpSetting' : 'ld-opus.checklist.edit.rerouteHelp')"
                :options="processOptions" :error="err(index, 'rerouteProcessId')" :disabled="disabled"
                @update:model-value="item.rerouteProcessId = $event || null" />
        </div>
        <div v-if="!disabled" class="lu-checklist-editor__tools">
            <button type="button" class="lu-setup__move" :disabled="index === 0" :aria-label="$tc('ld-opus.checklist.edit.up')" @click="move(index, -1)">
                <mt-icon name="regular-chevron-up-s" size="14px" />
            </button>
            <button type="button" class="lu-setup__move" :disabled="index === items.length - 1" :aria-label="$tc('ld-opus.checklist.edit.down')" @click="move(index, 1)">
                <mt-icon name="regular-chevron-down-s" size="14px" />
            </button>
            <button type="button" class="lu-cond__remove" :aria-label="$tc('ld-opus.checklist.edit.remove')" @click="items.splice(index, 1)">
                <mt-icon name="regular-trash" size="14px" />
            </button>
        </div>
    </div>

    <p v-if="!items.length" class="lu-muted">{{ $tc('ld-opus.checklist.edit.empty') }}</p>
    <div v-if="!disabled" class="lu-checklist-editor__add">
        <mt-button variant="secondary" size="small" :disabled="items.length >= max" @click="add">
            <mt-icon name="regular-plus-circle" size="14px" /> {{ $tc('ld-opus.checklist.edit.add') }}
        </mt-button>
        <span v-if="items.length >= max" class="lu-muted">{{ $tc('ld-opus.checklist.edit.max', 0, { n: max }) }}</span>
    </div>
</div>`,props:{items:{type:Array,required:!0},settingTypes:{type:Array,default:()=>[]},optionGroups:{type:Array,default:()=>[]},processes:{type:Array,default:()=>[]},errors:{type:Object,default:()=>({})},disabled:{type:Boolean,default:!1}},data(){return{max:20}},computed:{typeOptions(){return o.map(e=>({value:e,label:this.$tc(`ld-opus.checklist.edit.types.${e}`)}))},processOptions(){return[{value:"",label:this.$tc("ld-opus.checklist.edit.rerouteNone")},...this.processes.map(e=>({value:e.id,label:`${e.label}${e.active===!1?` – ${this.$tc("ld-opus.setup.inactive")}`:""}`}))]}},methods:{isNewItem(e){return!!e[d]},err(e,t){const l=this.errors[`checklist/${e}/${t}`];return l?{detail:l}:null},keyError(e){return r.test(e.key||"")?this.items.filter(t=>t.key===e.key).length>1?{detail:this.$tc("ld-opus.checklist.edit.keyTaken")}:null:{detail:this.$tc("ld-opus.checklist.edit.keyInvalid")}},settingOptions(e){return this.settingTypes.filter(t=>t.active||t.key===e.settingKey).map(t=>({value:t.key,label:`${t.label}${t.active?"":` – ${this.$tc("ld-opus.setup.inactive")}`}`}))},groupOptions(e){const t=this.optionGroups.map(l=>({value:l.group,label:`${l.label} (${l.group})`}));return t.length&&e.group&&!t.some(l=>l.value===e.group)&&t.unshift({value:e.group,label:e.group}),t},defaultLabel(e){var t,l;return e.type==="setting"?((t=this.settingTypes.find(i=>i.key===e.settingKey))==null?void 0:t.label)||"":e.type==="option"?((l=this.optionGroups.find(i=>i.group===e.group))==null?void 0:l.label)||e.group||"":this.$tc(`ld-opus.checklist.edit.types.${e.type}`)},text(e,t){return(e==null?void 0:e[t])||""},setText(e,t,l,i){const s={"de-DE":this.text(e[t],"de-DE"),"en-GB":this.text(e[t],"en-GB"),[l]:i};e[t]=s["de-DE"].trim()?{"de-DE":s["de-DE"],"en-GB":s["en-GB"].trim()?s["en-GB"]:null}:null},setType(e,t){e.type=t,delete e.settingKey,delete e.group,(t==="text"||t==="quantity")&&(e.emptyLabel=null,e.hideIfEmpty=!1),t==="text"&&(e.rerouteProcessId=null),this.autoKey(e)},setSource(e,t,l){e[t]=l||"",this.autoKey(e)},setKey(e,t){e.key=t.trim(),e[a]=!0},autoKey(e){if(!this.isNewItem(e)||e[a])return;const t={quantity:"quantity",material:"material",setting:e.settingKey?p(e.settingKey):"setting",option:e.group?p(e.group):"option",text:"check"}[e.type];let l=t,i=2;for(;this.items.some(s=>s!==e&&s.key===l);)l=`${t.slice(0,29)}_${i}`,i+=1;e.key=l},add(){const e=new Set(this.items.map(i=>i.type==="setting"&&i.settingKey==="material"?"material":i.type)),l={key:"",type:["quantity","material"].find(i=>!e.has(i))||"text",label:null,emptyLabel:null,hideIfEmpty:!1,rerouteProcessId:null,[d]:!0};this.items.push(l),this.autoKey(this.items[this.items.length-1])},move(e,t){const[l]=this.items.splice(e,1);this.items.splice(e+t,0,l)}}};function c(e){return(e||[]).map(t=>{const l={key:t.key,type:t.type,label:t.label||null,emptyLabel:["text","quantity"].includes(t.type)?null:t.emptyLabel||null,hideIfEmpty:["text","quantity"].includes(t.type)?!1:!!t.hideIfEmpty,rerouteProcessId:t.type==="text"?null:t.rerouteProcessId||null};return t.type==="setting"&&(l.settingKey=t.settingKey||""),t.type==="option"&&(l.group=t.group||""),l})}export{n as CHECKLIST_MAX,c as cleanChecklist,u as default};
