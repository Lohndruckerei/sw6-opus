import{o as c,i as u,e as p,w as o}from"./ld-opus-BSD0rCmX.js";const h={template:`
<ldd-workspace-frame
    class="ldd-page-frame"
    :route="workspaceRoute"
    :title="workspaceTitle"
    :icon="page.icon || 'regular-file-text'"
    :file-title="fileTitle"
    :embedded="true"
    :slim="slim"
    :station-id="state.station || null"
    :station-ws="state.ws || null"
    :design-switch="true"
>
    <template #actions>
        <button
            v-if="!slim && page.newWindow !== false"
            type="button"
            class="ldd-page-frame__action"
            v-tooltip="$tc('ldd-design.frame.openWindowHelp')"
            @click="openWindow"
        >
            <mt-icon name="regular-external-link" size="14px" />
            <span class="ldd-page-frame__action-text">{{ $tc('ldd-design.frame.openWindow') }}</span>
        </button>
        <button
            v-if="canFullView"
            type="button"
            class="ldd-page-frame__action"
            v-tooltip="$tc('ldd-design.frame.fullViewHelp')"
            @click="fullView"
        >
            <mt-icon name="regular-expand" size="14px" />
            <span class="ldd-page-frame__action-text">{{ $tc('ldd-design.frame.fullView') }}</span>
        </button>
    </template>
    <div ref="page" class="ldd-page-frame__page">
        <ldd-view-note v-if="page.notice" :sentence="$tc('ldd-design.viewNote.adminOnly')" />
        <slot v-else />
    </div>
</ldd-workspace-frame>`,props:{page:{type:Object,required:!0}},data(){var e,t;return{fileTitle:null,titleFor:null,state:((t=(e=o())==null?void 0:e.frameState)==null?void 0:t.call(e))||{},observer:null,pending:0,off:null}},computed:{registry(){return o()},slim(){var e;return u()||p(((e=this.$route)==null?void 0:e.query)||{})},workspace(){var l,a,i;if(this.page.setup||this.page.notice)return null;const e=((l=this.registry)==null?void 0:l.allowed())||[],t=this.page.workspace||this.state.workspace;return e.find(s=>s.route===t)||((i=(a=this.registry)==null?void 0:a.home)==null?void 0:i.call(a))||e[0]||null},workspaceRoute(){var e;return((e=this.workspace)==null?void 0:e.route)||this.page.workspace||this.$route.name},workspaceTitle(){return this.page.setup?this.$tc("ldd-design.workspace.setup"):this.page.notice?this.$tc("ldd-design.workspace.noAccess"):this.workspace?this.$tc(this.workspace.title):this.label},label(){const e=this.page.label;return e&&/^[a-z0-9-]+(\.[A-Za-z0-9_-]+)+$/.test(e)?this.$tc(e):e||""},canFullView(){var e,t;return!this.slim&&!!((t=(e=this.registry)==null?void 0:e.canFullView)!=null&&t.call(e))}},watch:{"$route.params":{deep:!0,handler(){this.loadTitle()}}},created(){var e,t;this.loadTitle(),this.off=((t=(e=this.registry)==null?void 0:e.onFrameChange)==null?void 0:t.call(e,()=>{this.state=this.registry.frameState()}))??null},mounted(){this.apply(),window.MutationObserver&&this.$refs.page&&(this.observer=new MutationObserver(()=>this.schedule()),this.observer.observe(this.$refs.page,{childList:!0,subtree:!0}))},beforeUnmount(){var e,t;(e=this.observer)==null||e.disconnect(),window.cancelAnimationFrame(this.pending),(t=this.off)==null||t.call(this)},methods:{loadTitle(){const e=JSON.stringify(this.$route.params||{});this.titleFor!==e&&(this.titleFor=e,this.fileTitle=this.label||null,typeof this.page.title=="function"&&Promise.resolve().then(()=>this.page.title(this.$route)).then(t=>{this.titleFor===e&&t&&(this.fileTitle=String(t))}).catch(()=>null))},schedule(){this.pending||(this.pending=window.requestAnimationFrame(()=>{this.pending=0,this.apply()}))},apply(){const e=this.$refs.page;if(!e)return;const t=(i,s)=>i.classList.toggle("ldd-is-hidden",s),l=Array.isArray(this.page.tabs)&&this.page.tabs.length?this.page.tabs:null;l&&e.querySelectorAll(".sw-tabs-item[href]").forEach(i=>{const s=i.getAttribute("href")||"";let r=null;try{r=this.$router.resolve(s.replace(/^#/,"")).name}catch{r=null}t(i,!!r&&!l.includes(r))});const a=Array.isArray(this.page.cards)?this.page.cards:null;a&&[...e.querySelectorAll(".sw-page__main-content .mt-card, .sw-page__main-content .sw-card")].filter(s=>{var r;return!((r=s.parentElement)!=null&&r.closest(".mt-card, .sw-card"))}).forEach(s=>{const r=a.some(n=>{try{return s.matches(n)||!!s.querySelector(n)||!!s.closest(n)}catch{return!1}});t(s,!r)}),(this.page.hide||[]).forEach(i=>{try{e.querySelectorAll(i).forEach(s=>t(s,!0))}catch{}})},openWindow(){c({name:this.$route.name,params:this.$route.params,query:this.$route.query})},fullView(){var e;(e=this.registry)==null||e.setFrameState({on:!1}),this.$router.replace({name:this.$route.name,params:this.$route.params,query:{...this.$route.query,ldd:"full"}})}}};export{h as default};
