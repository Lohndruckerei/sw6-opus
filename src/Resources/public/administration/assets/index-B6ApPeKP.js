import{w as a,f as l,a as d,b as r,W as n}from"./widget-4zIb5M_j.js";import"./format-CI0EC6MI.js";const g={template:`
<article
    class="ldd-widget"
    :class="classes"
    :aria-busy="loading ? 'true' : 'false'"
>
    <header class="ldd-widget__head">
        <mt-icon v-if="widget.icon" :name="widget.icon" size="14px" class="ldd-widget__icon" />
        <h3 class="ldd-widget__title" :title="heading">{{ heading }}</h3>
        <mt-icon v-if="isRequired" name="regular-lock" size="12px" class="ldd-widget__lock" v-tooltip="$tc('ldd-design.widget.' + (widget.movable || item?.movable ? 'requiredMovable' : 'required'))" />
        <span class="ldd-widget__tools">
            <button
                v-if="hasSettings"
                type="button"
                class="ldd-widget__tool"
                :aria-label="$t('ldd-design.widget.settingsOf', { name: heading })"
                v-tooltip="$tc('ldd-design.widget.settings')"
                @click.stop="$emit('settings', current)"
            ><mt-icon name="regular-cog-s" size="14px" /></button>
            <button
                v-if="editing && !isRequired"
                type="button"
                class="ldd-widget__tool is--remove"
                :aria-label="$t('ldd-design.widget.removeOf', { name: heading })"
                v-tooltip="$tc('ldd-design.widget.remove')"
                @click.stop="$emit('remove', current)"
            ><mt-icon name="regular-times-s" size="14px" /></button>
        </span>
    </header>

    <div v-if="editing && sizeOptions.length > 1" class="ldd-widget__sizes" role="group" :aria-label="$tc('ldd-design.widget.size')">
        <button
            v-for="option in sizeOptions"
            :key="option"
            type="button"
            :aria-pressed="option === currentSize ? 'true' : 'false'"
            :class="{ 'is--active': option === currentSize }"
            v-tooltip="$tc('ldd-design.widget.sizes.' + option)"
            @click.stop="$emit('resize', option, current)"
        >{{ option.toUpperCase() }}</button>
    </div>

    <component
        :is="target ? 'a' : 'div'"
        class="ldd-widget__body"
        :href="target ? '#' : null"
        @click="onOpen"
    >
        <slot :size="currentSize" :data="tileData" :widget="widget" :loading="loading" :error="error">
            <p v-if="error" class="ldd-widget__error">
                <mt-icon name="regular-exclamation-triangle" size="14px" />
                {{ $tc('ldd-design.widget.error') }}
            </p>
            <template v-else>
                <b v-if="loading || !isEmpty" class="ldd-widget__value">
                    {{ loading ? '…' : value }}<small v-if="unit" class="ldd-widget__unit">{{ unit }}</small>
                </b>
                <span v-if="compare" class="ldd-widget__text">{{ compare }}</span>
                <span v-if="hint" class="ldd-widget__text">{{ hint }}</span>

                <ul v-if="currentSize !== 's' && rows.length" class="ldd-widget__rows">
                    <li v-for="(row, index) in rows" :key="index">
                        <a v-if="row.to && !editing && !target" href="#" @click.prevent.stop="$emit('open', row.to)">{{ row.label }}</a>
                        <span v-else>{{ row.label }}</span>
                        <b v-if="row.value">{{ row.value }}</b>
                    </li>
                </ul>

                <div v-if="currentSize === 'l' && bars.length" class="ldd-widget__chart" role="img" :aria-label="chartLabel">
                    <i
                        v-for="(bar, index) in bars"
                        :key="index"
                        :style="{ height: bar.height + '%' }"
                        :title="bar.title"
                    />
                </div>
                <p v-if="!loading && isEmpty" class="ldd-widget__empty">{{ empty || $tc('ldd-design.widget.empty') }}</p>
            </template>
        </slot>
    </component>
</article>`,emits:["open","settings","remove","resize"],props:{widget:{type:Object,required:!1,default:()=>({})},item:{type:Object,required:!1,default:null},data:{type:Object,required:!1,default:null},tile:{type:Object,required:!1,default:null},title:{type:String,required:!1,default:null},size:{type:String,required:!1,default:null},sizes:{type:Array,required:!1,default:null},required:{type:Boolean,required:!1,default:void 0},to:{type:Object,required:!1,default:null},state:{type:String,required:!1,default:null},empty:{type:String,required:!1,default:null},loading:{type:Boolean,required:!1,default:!1},error:{type:Boolean,required:!1,default:!1},editing:{type:Boolean,required:!1,default:!1}},computed:{current(){return this.item||this.widget},tileData(){return this.data||this.tile||this.widget.data||null},currentSize(){var e;return r(this.size||((e=this.item)==null?void 0:e.size)||this.widget.size)},sizeOptions(){const e=this.sizes||this.widget.sizes,i=Array.isArray(e)&&e.length?e.map(r):[this.currentSize];return n.filter(s=>i.includes(s))},isRequired(){var e;return this.required!==void 0?this.required:!!(this.widget.required||(e=this.item)!=null&&e.required)},hasSettings(){return d(this.widget).length>0},heading(){var e;return this.title||a(this,this.widget.label||((e=this.tileData)==null?void 0:e.label))||this.widget.key||""},target(){var e;return this.editing?null:this.to||((e=this.tileData)==null?void 0:e.to)||this.widget.to||null},format(){var e;return((e=this.tileData)==null?void 0:e.format)||"number"},value(){var e;return l((e=this.tileData)==null?void 0:e.value,this.format)},unit(){var e;return["number","text"].includes(this.format)&&!this.loading&&((e=this.tileData)==null?void 0:e.unit)||""},hint(){var e,i;return a(this,((e=this.tileData)==null?void 0:e.hint)||((i=this.tileData)==null?void 0:i.text)||"")},compare(){var t;const e=(t=this.tileData)==null?void 0:t.compare;if(!e||e.value===void 0||e.value===null)return"";const i={up:"↑ ",down:"↓ ",flat:"→ "}[e.trend]||"",s=a(this,e.label)||this.$tc("ldd-design.home.compare");return`${i}${s}: ${l(e.value,this.format)}${this.unit?` ${this.unit}`:""}`},rows(){var i,s;const e=this.currentSize==="l"?5:8;return(((i=this.tileData)==null?void 0:i.rows)||((s=this.tileData)==null?void 0:s.items)||[]).slice(0,e).map(t=>({label:a(this,t.label),value:t.value===void 0||t.value===null?"":l(t.value,t.format||this.format),to:t.to||null}))},bars(){var s;const e=Array.isArray((s=this.tileData)==null?void 0:s.series)?this.tileData.series.slice(-31):[],i=Math.max(0,...e.map(t=>Number(t.value)||0));return e.map(t=>({height:i?Math.max(3,Math.round((Number(t.value)||0)/i*100)):3,title:`${a(this,t.label)}: ${l(t.value,this.format)}`}))},chartLabel(){return this.bars.map(e=>e.title).join(", ")},isEmpty(){return!this.tileData||this.tileData.value===void 0&&!this.rows.length&&!this.bars.length},classes(){var e;return[`is--${this.currentSize}`,this.state||(e=this.tileData)!=null&&e.state?`is--${this.state||this.tileData.state}`:null,{"is--editing":this.editing,"is--required":this.isRequired,"is--link":!!this.target,"is--error":this.error}]}},methods:{onOpen(e){this.target&&(e.preventDefault(),this.$emit("open",this.target))}}};export{g as default};
