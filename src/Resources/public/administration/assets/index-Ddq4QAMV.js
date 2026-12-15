import{f as r,a as l}from"./format-CDK1nuCj.js";const a={template:`
<div class="ldd-timeline" :class="lddDesignClass">
    <mt-loader v-if="loading" size="24px" class="ldd-timeline__loader" />
    <p v-else-if="error" class="ldd-timeline__error">
        <mt-icon name="regular-exclamation-triangle" size="14px" />
        {{ error }}
    </p>
    <p v-else-if="!sorted.length" class="ldd-muted ldd-timeline__empty">{{ emptyText || $tc('ldd-design.timeline.empty') }}</p>
    <ol v-else class="ldd-timeline__list">
        <template v-for="(entry, index) in shown" :key="entry.key || index">
            <li v-if="groupByDay && dayChanges(index)" class="ldd-timeline__day">{{ formatDate(entry.at, { weekday: true }) }}</li>
            <li class="ldd-timeline__entry" :class="'is--' + (entry.state || 'info')">
                <span class="ldd-timeline__dot"><mt-icon :name="entry.icon || iconFor(entry.state)" size="12px" /></span>
                <div class="ldd-timeline__body">
                    <div class="ldd-timeline__text">
                        <router-link v-if="entry.to" :to="entry.to">{{ entry.text }}</router-link>
                        <template v-else>{{ entry.text }}</template>
                    </div>
                    <blockquote v-if="entry.reason" class="ldd-timeline__reason">{{ entry.reason }}</blockquote>
                    <div v-if="entry.detail" class="ldd-timeline__detail">{{ entry.detail }}</div>
                    <div class="ldd-timeline__meta">
                        <span v-if="entry.who">{{ entry.who }}</span>
                        <span v-if="entry.who && entry.at"> · </span>
                        <time v-if="entry.at" :datetime="String(entry.at)">{{ formatDateTime(entry.at, { short: true }) }}</time>
                    </div>
                </div>
            </li>
        </template>
    </ol>
    <button
        v-if="!loading && !error && hidden > 0"
        type="button"
        class="ldd-timeline__more"
        @click="expanded = true"
    >{{ $tc('ldd-design.timeline.showAll', sorted.length, { count: sorted.length }) }}</button>
    <button
        v-else-if="expanded && limit && sorted.length > limit"
        type="button"
        class="ldd-timeline__more"
        @click="expanded = false"
    >{{ $tc('ldd-design.timeline.showLess') }}</button>
</div>`,mixins:[Shopware.Mixin.getByName("ldd-design")],props:{entries:{type:Array,default:()=>[]},loading:{type:Boolean,default:!1},error:{type:String,default:null},emptyText:{type:String,default:""},limit:{type:Number,default:0},order:{type:String,default:"desc",validator:e=>["desc","asc"].includes(e)},groupByDay:{type:Boolean,default:!1}},data(){return{expanded:!1}},computed:{sorted(){const e=i=>{const t=Date.parse(i.at);return Number.isNaN(t)?0:t},n=(this.entries||[]).filter(Boolean).slice();return n.sort((i,t)=>this.order==="desc"?e(t)-e(i):e(i)-e(t)),n},shown(){return this.limit&&!this.expanded?this.sorted.slice(0,this.limit):this.sorted},hidden(){return this.sorted.length-this.shown.length}},methods:{formatDate:l,formatDateTime:r,iconFor(e){return{ok:"regular-checkmark-xs",warn:"regular-exclamation-triangle",err:"regular-times-s"}[e]||"regular-circle-xs"},dayChanges(e){return e===0?!0:l(this.shown[e].at)!==l(this.shown[e-1].at)}}};export{a as default};
