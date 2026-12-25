import{f as i}from"./format-CI0EC6MI.js";const r={template:`
<div v-if="entries.length" class="lu-instructions">
    <p v-for="entry in entries" :key="entry.key" class="lu-instructions__item" :title="entry.title">
        <mt-icon name="regular-exclamation-circle" size="16px" />
        <span><strong>{{ entry.label }}</strong> {{ entry.text }}</span>
    </p>
</div>`,props:{job:{type:Object,default:null},step:{type:Object,default:null}},computed:{entries(){return[["step",this.step],["job",this.job]].filter(([,t])=>t&&t.text).map(([t,e])=>{var s;return{key:t,text:e.text,label:this.$tc(t==="step"?"ld-opus.route.instructionHere":"ld-opus.route.instructionAllShort"),title:this.$tc("ld-opus.route.instructionBy",0,{name:((s=e.by)==null?void 0:s.name)||"–",time:i(e.at,{short:!0})})}})}}};export{r as default};
