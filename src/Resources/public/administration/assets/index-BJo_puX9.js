const i={off:0,ok:1,warn:2,err:3},d=t=>t.reduce((e,l)=>(i[l]||0)>(i[e]||0)?l:e,"ok"),a=t=>t.count>0||["warn","err"].includes(t.state),n={template:`
<div class="ldd-tile-board">
    <div class="ldd-tile-board__head">
        <div
            v-if="flow && groupList.length > 1"
            class="ldd-tile-board__flow"
            role="group"
            :aria-label="$tc('ldd-design.tileBoard.flowLabel')"
        >
            <button
                v-for="group in groupList"
                :key="group.key"
                type="button"
                class="ldd-tile-board__segment"
                :class="'is--' + group.flowState"
                :style="{ flexGrow: group.weight }"
                :title="group.label + ': ' + group.total + ' ' + $tc('ldd-design.tileBoard.open')"
                @click="scrollTo(group.key)"
            >
                <span class="ldd-tile-board__segment-label">
                    <mt-icon v-if="group.state === 'err' || group.state === 'warn'" name="regular-exclamation-triangle" size="12px" />
                    {{ group.label }} <b>{{ group.total }}</b>
                    <template v-if="group.stateLabel && group.state !== 'ok'"> · {{ group.stateLabel }}</template>
                </span>
                <span class="ldd-tile-board__segment-bar"></span>
            </button>
        </div>
        <div class="ldd-filters ldd-tile-board__filter" role="group" :aria-label="$tc('ldd-design.tileBoard.filterLabel')">
            <button type="button" class="ldd-filter" :class="{ 'is--active': !showAll }" :aria-pressed="!showAll ? 'true' : 'false'" @click="showAll = false">
                {{ $tc('ldd-design.tileBoard.withWork') }} <b>{{ workCount }}</b>
            </button>
            <button type="button" class="ldd-filter" :class="{ 'is--active': showAll }" :aria-pressed="showAll ? 'true' : 'false'" @click="showAll = true">
                {{ $tc('ldd-design.tileBoard.all') }} <b>{{ itemCount }}</b>
            </button>
        </div>
    </div>

    <section
        v-for="group in groupList"
        :key="group.key"
        :ref="'group-' + group.key"
        class="ldd-tile-board__group"
        :class="'is--' + group.state"
        :aria-label="group.label"
    >
        <h3 class="ldd-tile-board__title">
            <span class="ldd-tile-board__dot" :style="group.color ? { background: 'var(--ldd-' + group.color + ')' } : null"></span>
            {{ group.label }}
            <span class="ldd-tile-board__sub">
                {{ group.total }} {{ $tc('ldd-design.tileBoard.open') }}<template v-if="group.stateLabel && group.state !== 'ok'"> · {{ group.stateLabel }}</template>
            </span>
        </h3>
        <div class="ldd-tile-board__grid">
            <button
                v-for="item in group.visible"
                :key="item.name"
                type="button"
                class="ldd-tile-board__tile"
                :class="['is--' + (item.state || 'ok'), { 'is--idle': !hasWork(item), 'is--inactive': item.inactive }]"
                @click="$emit('select', item.name)"
            >
                <span class="ldd-tile-board__name">
                    <mt-icon :name="item.icon || 'regular-cog'" size="14px" />
                    {{ item.label }}
                </span>
                <span class="ldd-tile-board__count">{{ item.count }}</span>
                <span v-if="item.parts && item.count" class="ldd-tile-board__parts" aria-hidden="true">
                    <span class="is--active" :style="{ flexGrow: item.parts.active || 0 }"></span>
                    <span class="is--waiting" :style="{ flexGrow: item.parts.waiting || 0 }"></span>
                    <span class="is--blocked" :style="{ flexGrow: item.parts.blocked || 0 }"></span>
                </span>
                <span class="ldd-tile-board__meta">
                    {{ (item.state === 'warn' || item.state === 'err') && item.stateText ? item.stateText : (item.meta || (hasWork(item) ? '' : $tc('ldd-design.tileBoard.idle'))) }}
                </span>
            </button>
            <button
                v-if="group.idle.length"
                type="button"
                class="ldd-tile-board__tile is--idle is--summary"
                :title="$tc('ldd-design.tileBoard.showIdle')"
                @click="showAll = true"
            >
                <span class="ldd-tile-board__name">{{ group.idle.map((item) => item.label).join(', ') }}</span>
                <span class="ldd-tile-board__meta">{{ $tc('ldd-design.tileBoard.idle') }}</span>
            </button>
        </div>
    </section>

    <div class="ldd-tile-board__legend" aria-hidden="true">
        <span><i class="is--active"></i>{{ $tc('ldd-design.tileBoard.parts.active') }}</span>
        <span><i class="is--waiting"></i>{{ $tc('ldd-design.tileBoard.parts.waiting') }}</span>
        <span><i class="is--blocked"></i>{{ $tc('ldd-design.tileBoard.parts.blocked') }}</span>
    </div>
</div>`,emits:["select"],props:{groups:{type:Array,required:!0},flow:{type:Boolean,default:!0},showAllDefault:{type:Boolean,default:!1}},data(){return{showAll:this.showAllDefault}},computed:{groupList(){return this.groups.filter(t=>{var e;return(e=t.items)==null?void 0:e.length}).map(t=>{const e=t.items.reduce((s,r)=>s+(r.count||0),0),l=t.state||d(t.items.map(s=>s.state||"ok")),o=this.showAll?[]:t.items.filter(s=>!a(s));return{...t,total:e,state:l,flowState:e||l!=="ok"?l:"off",weight:Math.max(e,1),idle:o,visible:this.showAll?t.items:t.items.filter(a)}})},itemCount(){return this.groupList.reduce((t,e)=>t+e.items.length,0)},workCount(){return this.groupList.reduce((t,e)=>t+e.items.filter(a).length,0)}},methods:{hasWork:a,scrollTo(t){var l;const e=this.$refs[`group-${t}`];(l=Array.isArray(e)?e[0]:e)==null||l.scrollIntoView({behavior:"smooth",block:"start"})}}};export{n as default};
