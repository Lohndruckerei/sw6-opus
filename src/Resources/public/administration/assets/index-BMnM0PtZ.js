import n,{apiError as c,http as h,headers as b}from"./opus-api-B6bXFDUy.js";import{e as m,s as f,f as k,g as y}from"./ld-opus-CpEc-WXs.js";const j={template:`
<div class="lu-problem-host">
    <lu-problem-modal
        v-if="job && step"
        :job-number="job.jobNumber"
        :station-name="stationName"
        :busy="busy"
        :error="error"
        :checklist="step.checklist || null"
        :already-blocked="step.status === 'blocked'"
        :workspaces="workspaces"
        @close="close(false)"
        @confirm="submit"
    />
</div>`,mixins:[Shopware.Mixin.getByName("notification")],data(){return{request:null,job:null,step:null,workspaces:[],busy:!1,error:null}},computed:{stationName(){var s,t,e,o;return((t=(s=this.step)==null?void 0:s.station)==null?void 0:t.name)||((o=(e=this.step)==null?void 0:e.process)==null?void 0:o.label)||""}},created(){y(this)},beforeUnmount(){k(this)},methods:{open(s){return this.request&&this.close(!1),new Promise(t=>{this.request={context:s,resolve:t},this.load(s)})},async load(s){const t=f(s.stepKey);try{const e=await n.stepJob(t),o=(e.steps||[]).find(r=>r.id===t)||null;if(!o||!["waiting","in_progress","blocked"].includes(o.status)){this.createNotificationInfo({message:this.$tc("ld-opus.problem.notOpen")}),this.close(!1);return}this.workspaces=await this.loadWorkspaces(s),this.job=e,this.step=o}catch(e){this.createNotificationError({message:c(e).detail||this.$tc("ld-opus.errors.action")}),this.close(!1)}},async loadWorkspaces(s){if(!s.ordoOrderId||!s.positionId)return[];try{const{data:t}=await h().get(`/_action/ld-ordo/order/${s.ordoOrderId}/actions`,{headers:b()});return m(t,s.positionId)}catch{return[]}},async submit({reasonCode:s,note:t,checkKeys:e,holdJob:o,workspaceId:r}){this.busy=!0,this.error=null;const i=this.step.status;try{await n.block(this.step.id,i,s,t,e,{holdJob:i==="blocked"?!1:o,workspaceId:r}),this.createNotificationWarning({message:this.$tc(o&&i!=="blocked"?"ld-opus.notify.blocked":"ld-opus.notify.problemReported",0,{number:this.job.jobNumber,station:this.stationName})}),this.close(!0)}catch(u){const{status:p,meta:a,detail:l}=c(u);if(p===422){this.error=((a==null?void 0:a.errors)||[]).map(d=>d.message).join(" ")||l;return}this.createNotificationError({message:l||this.$tc("ld-opus.errors.action")}),this.close(!1)}finally{this.busy=!1}},close(s){const t=this.request;this.request=null,this.job=null,this.step=null,this.workspaces=[],this.error=null,t==null||t.resolve(s)}}};export{j as default};
