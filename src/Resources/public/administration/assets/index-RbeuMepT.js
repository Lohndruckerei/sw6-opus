import r from"./opus-api-xbI6gr2k.js";import{l as a}from"./ld-opus-7PrVPL0E.js";const{Mixin:n}=Shopware,d={template:`
<sw-modal class="lu-modal lu-ticket-modal" :class="lddDesignClass" :title="$tc('ld-opus.ticket.windowTitle', 0, { number: jobNumber })" variant="large" @modal-close="$emit('close')">
    <mt-banner v-if="changedJob" variant="attention" :title="$tc('ld-opus.configuration.changedTitle')">
        {{ $tc(retryStep ? 'ld-opus.configuration.changedText' : 'ld-opus.configuration.changedGone') }}
    </mt-banner>
    <mt-banner v-if="outdated && !printed" variant="attention">{{ $tc('ld-opus.ticket.outdated') }}</mt-banner>
    <p v-if="error" class="lu-form__error" role="alert">{{ error }}</p>
    <mt-loader v-if="isLoading && !preview" />
    <!-- eigenes Dokument ohne Skripte: Die Stile des Laufzettels bleiben unter sich, Papier bleibt auch im dunklen Design weiß -->
    <iframe
        v-if="preview"
        ref="paper"
        class="lu-ticket-modal__paper"
        sandbox="allow-same-origin"
        :srcdoc="paper"
        :style="{ height: height + 'px' }"
        :title="$tc('ld-opus.ticket.windowTitle', 0, { number: jobNumber })"
        @load="fit"
    ></iframe>
    <template #modal-footer>
        <span v-if="printing" class="ldd-muted lu-ticket-modal__wait" role="status">{{ $tc('ld-opus.ticket.printing') }}</span>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('ld-opus.setup.close') }}</mt-button>
        <mt-button v-if="canPrint" :variant="retryStep ? 'secondary' : 'primary'" size="small" :disabled="printing" :is-loading="printing" @click="print">
            <mt-icon name="regular-printer" size="14px" /> {{ $tc('ld-opus.ticket.print') }}
        </mt-button>
        <mt-button v-if="retryStep" variant="primary" size="small" :disabled="printing" @click="$emit('retry', retryStep)">{{ $tc('ld-opus.configuration.retry.' + action) }}</mt-button>
    </template>
</sw-modal>`,mixins:[n.getByName("notification"),n.getByName("ldd-design")],emits:["close","retry","printed"],props:{jobId:{type:String,required:!0},jobNumber:{type:String,required:!0},stepId:{type:String,default:null},stationId:{type:String,default:null},version:{type:[String,Number],default:null},outdated:{type:Boolean,default:!1},canPrint:{type:Boolean,default:!1},changedJob:{type:Object,default:null},action:{type:String,default:"start"}},data(){return{preview:null,isLoading:!1,printing:!1,printed:!1,error:null,height:480}},computed:{paper(){return`<!doctype html><html><head><meta charset="utf-8"><style>body{margin:16px;background:#fff;color:#000;font-family:Arial,Helvetica,sans-serif;font-size:10pt}h1{font-size:14pt;margin:0 0 8px}</style></head><body>${this.preview.html}</body></html>`},retryStep(){var e,i;const t=((e=this.changedJob)==null?void 0:e.steps.find(o=>o.id===this.stepId))||null;return t&&t.status==="waiting"&&t.allowedActions.includes(this.action)&&(!this.stationId||((i=t.station)==null?void 0:i.id)===this.stationId)?t:null}},watch:{version(){this.load()},changedJob(){this.load()}},created(){this.load()},methods:{async load(){this.isLoading=!0,this.error=null;try{this.preview=await r.ticketPreview(this.jobId)}catch(t){const{code:e,detail:i}=a(t);this.error=e==="DEMO"?this.$tc("ld-opus.ticket.demo"):i||this.$tc("ld-opus.errors.load")}finally{this.isLoading=!1}},fit(){var e,i;const t=(i=(e=this.$refs.paper)==null?void 0:e.contentDocument)==null?void 0:i.body;t&&(this.height=Math.max(240,t.scrollHeight+32))},async print(){this.printing=!0,this.error=null;try{const t=await r.ticket(this.jobId);this.printed=!0,this.$emit("printed",t),await r.openDocument(t.documentId,t.deepLinkCode)||this.createNotificationInfo({message:this.$tc("ld-opus.ticket.demo")})}catch(t){this.error=a(t).detail||this.$tc("ld-opus.ticket.openFailed")}finally{this.printing=!1}}}};export{d as default};
