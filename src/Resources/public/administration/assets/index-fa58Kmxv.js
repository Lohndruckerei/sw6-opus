const p={name:"lu-condition-node",template:`
<div class="lu-cond" :class="isGroup ? 'lu-cond--group' : 'lu-cond--leaf'">
    <template v-if="isGroup">
        <div class="lu-cond__head">
            <mt-select
                v-model="node.type"
                class="lu-cond__join"
                :label="depth === 0 ? $tc('ld-opus.setup.cond.joinLabel') : $tc('ld-opus.setup.cond.joinLabelNested')"
                :help-text="$tc('ld-opus.setup.cond.joinHelp')"
                :options="joinOptions"
                :disabled="disabled"
            />
            <mt-button v-if="depth > 0 && !disabled" variant="secondary" size="small" @click="$emit('remove')">
                <mt-icon name="regular-trash" size="14px" /> {{ $tc('ld-opus.setup.cond.removeGroup') }}
            </mt-button>
        </div>
        <p v-if="!node.conditions.length" class="ldd-muted lu-cond__always">{{ $tc('ld-opus.setup.cond.always') }}</p>
        <lu-condition-node
            v-for="(child, index) in node.conditions"
            :key="index"
            :node="child"
            :types="types"
            :vocabulary="vocabulary"
            :errors="errors"
            :path="path + '/conditions/' + index"
            :depth="depth + 1"
            :disabled="disabled"
            @remove="node.conditions.splice(index, 1)"
        />
        <div v-if="!disabled" class="lu-cond__add">
            <mt-select
                v-model="addType"
                class="lu-cond__add-type"
                :label="$tc('ld-opus.setup.cond.addLabel')"
                :help-text="$tc('ld-opus.setup.cond.addHelp')"
                :options="typeOptions"
            />
            <mt-button variant="secondary" size="small" :disabled="!addType" @click="addCondition">
                <mt-icon name="regular-plus-circle" size="14px" /> {{ $tc('ld-opus.setup.cond.add') }}
            </mt-button>
            <mt-button v-if="depth < maxDepth - 1" variant="secondary" size="small" @click="addGroup">
                {{ $tc('ld-opus.setup.cond.addGroup') }}
            </mt-button>
        </div>
    </template>

    <template v-else>
        <div class="lu-cond__row">
            <strong class="lu-cond__type">{{ type ? type.label : node.type }}</strong>

            <template v-if="kind === 'optionKeys'">
                <mt-select v-model="node.group" :label="$tc('ld-opus.setup.cond.group')" :help-text="$tc('ld-opus.setup.cond.groupHelp')"
                    :options="groupOptions" :error="err('/group')" :disabled="disabled" />
            </template>

            <template v-if="kind === 'keys' || kind === 'optionKeys'">
                <mt-select v-model="node.operator" :label="$tc('ld-opus.setup.cond.operator')" :help-text="$tc('ld-opus.setup.cond.operatorListHelp')"
                    :options="listOperators" :disabled="disabled" />
                <mt-select v-model="node.values" :label="$tc('ld-opus.setup.cond.values')" :help-text="$tc('ld-opus.setup.cond.valuesHelp')"
                    :options="valueOptions" enable-multi-selection :error="err('/values')" :disabled="disabled" />
                <mt-text-field v-if="!disabled" v-model="freeValue" :label="$tc('ld-opus.setup.cond.freeValue')"
                    :help-text="$tc('ld-opus.setup.cond.freeValueHelp')" @keydown.enter.prevent="addFreeValue" />
            </template>

            <template v-if="kind === 'printKeys'">
                <mt-select v-model="node.field" :label="$tc('ld-opus.setup.cond.printField')" :help-text="$tc('ld-opus.setup.cond.printFieldHelp')"
                    :options="printFieldOptions" :error="err('/field')" :disabled="disabled" @update:model-value="node.values = []" />
                <mt-select v-model="node.operator" :label="$tc('ld-opus.setup.cond.operator')" :help-text="$tc('ld-opus.setup.cond.operatorPrintHelp')"
                    :options="listOperators" :disabled="disabled" />
                <mt-select v-model="node.values" :label="$tc('ld-opus.setup.cond.values')" :help-text="$tc('ld-opus.setup.cond.printValuesHelp')"
                    :options="printValueOptions" enable-multi-selection :error="err('/values')" :disabled="disabled" />
            </template>

            <template v-if="kind === 'number'">
                <mt-select v-if="type && type.dimensions && type.dimensions.length" v-model="node.dimension" :label="$tc('ld-opus.setup.cond.dimension')"
                    :help-text="$tc('ld-opus.setup.cond.dimensionHelp')" :options="dimensionOptions" :error="err('/dimension')" :disabled="disabled" />
                <mt-select v-model="node.operator" :label="$tc('ld-opus.setup.cond.operator')" :help-text="$tc('ld-opus.setup.cond.operatorNumberHelp')"
                    :options="numberOperators" :error="err('/operator')" :disabled="disabled" />
                <mt-number-field v-model="node.value" :label="valueLabel" :help-text="$tc('ld-opus.setup.cond.valueHelp')"
                    :error="err('/value')" :disabled="disabled" />
            </template>

            <template v-if="kind === 'boolean'">
                <mt-switch v-model="node.value" :label="$tc('ld-opus.setup.cond.expressYes')" :help-text="$tc('ld-opus.setup.cond.expressHelp')" :disabled="disabled" />
            </template>

            <p v-if="kind === 'custom'" class="ldd-muted">{{ $tc('ld-opus.setup.cond.custom') }}</p>

            <button v-if="!disabled" type="button" class="lu-cond__remove" :aria-label="$tc('ld-opus.setup.cond.remove')" @click="$emit('remove')">
                <mt-icon name="regular-trash" size="14px" />
            </button>
        </div>
        <p v-if="err('/type')" class="lu-form__error">{{ errors[path + '/type'] }}</p>
        <p v-if="err('')" class="lu-form__error">{{ errors[path] }}</p>
    </template>
</div>`,emits:["remove"],props:{node:{type:Object,required:!0},types:{type:Array,default:()=>[]},vocabulary:{type:Object,default:()=>({calculation:[],material:[],options:[],print:[]})},errors:{type:Object,default:()=>({})},path:{type:String,default:"conditions"},depth:{type:Number,default:0},disabled:{type:Boolean,default:!1}},data(){return{addType:null,freeValue:"",maxDepth:5}},computed:{isGroup(){return this.node.type==="all"||this.node.type==="any"},type(){return this.types.find(e=>e.type===this.node.type)||null},kind(){return this.type?this.type.kind:"custom"},joinOptions(){return[{value:"all",label:this.$tc("ld-opus.setup.cond.all")},{value:"any",label:this.$tc("ld-opus.setup.cond.any")}]},typeOptions(){return this.types.map(e=>({value:e.type,label:e.label}))},listOperators(){return[{value:"in",label:this.$tc("ld-opus.setup.cond.ops.in")},{value:"notIn",label:this.$tc("ld-opus.setup.cond.ops.notIn")}]},numberOperators(){return["gt","gte","lt","lte","eq"].map(e=>({value:e,label:this.$tc(`ld-opus.setup.cond.ops.${e}`)}))},dimensionOptions(){var e;return(((e=this.type)==null?void 0:e.dimensions)||[]).map(t=>({value:t,label:this.$tc(`ld-opus.setup.cond.dims.${t}`)}))},groupOptions(){const e=this.vocabulary.options||[],t=e.map(o=>({value:o.group,label:`${o.label} (${o.group})`}));return this.node.group&&!e.some(o=>o.group===this.node.group)&&t.push({value:this.node.group,label:this.node.group}),t},valueOptions(){var o;let e=[];this.kind==="optionKeys"?e=((o=(this.vocabulary.options||[]).find(l=>l.group===this.node.group))==null?void 0:o.values)||[]:e=this.vocabulary[this.node.type]||[];const t=e.map(l=>({value:l.key,label:`${l.label} (${l.key})`}));return(this.node.values||[]).forEach(l=>{t.some(s=>s.value===l)||t.push({value:l,label:l})}),t},printFieldOptions(){const e=this.vocabulary.print||[],t=e.map(o=>({value:o.field,label:o.label}));return this.node.field&&!e.some(o=>o.field===this.node.field)&&t.push({value:this.node.field,label:this.node.field}),t},printValueOptions(){var o;const t=(((o=(this.vocabulary.print||[]).find(l=>l.field===this.node.field))==null?void 0:o.values)||[]).map(l=>({value:l.key,label:l.label}));return(this.node.values||[]).forEach(l=>{t.some(s=>s.value===l)||t.push({value:l,label:String(l)})}),t},valueLabel(){var t;const e=this.node.dimension==="area"?"m²":((t=this.type)==null?void 0:t.unit)||"";return e?`${this.$tc("ld-opus.setup.cond.value")} (${e})`:this.$tc("ld-opus.setup.cond.value")}},methods:{err(e){const t=this.errors[this.path+e];return t?{detail:t}:null},addCondition(){var o,l,s,d,n;const e=this.types.find(i=>i.type===this.addType);if(!e)return;const t={type:e.type};e.kind==="keys"||e.kind==="optionKeys"?(Object.assign(t,{operator:"in",values:[]}),e.kind==="optionKeys"&&(t.group=((l=(o=this.vocabulary.options)==null?void 0:o[0])==null?void 0:l.group)||"")):e.kind==="printKeys"?Object.assign(t,{field:((d=(s=this.vocabulary.print)==null?void 0:s[0])==null?void 0:d.field)||"sides",operator:"in",values:[]}):e.kind==="number"?(Object.assign(t,{operator:"gte",value:0}),(n=e.dimensions)!=null&&n.length&&(t.dimension=e.dimensions.includes("longSide")?"longSide":e.dimensions[0])):e.kind==="boolean"&&(t.value=!0),this.node.conditions.push(t),this.addType=null},addGroup(){this.node.conditions.push({type:this.node.type==="all"?"any":"all",conditions:[]})},addFreeValue(){const e=this.freeValue.trim();e&&!(this.node.values||[]).includes(e)&&(this.node.values=[...this.node.values||[],e]),this.freeValue=""}}};export{p as default};
