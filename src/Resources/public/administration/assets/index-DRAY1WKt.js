import{l,j as o}from"./job-kinds-vSZU6cJs.js";import"./ld-opus-mhEJClsD.js";import"./opus-api-B1TE1khh.js";const p={template:`
<span
    v-if="kind"
    class="lu-chip lu-kind-chip"
    :style="{ '--lu-t': info.color }"
    :title="title"
>
    <mt-icon class="lu-chip__icon" :name="icon" size="12px" />
    <span class="lu-chip__label">{{ label }}</span>
</span>`,props:{kind:{type:String,default:null},counter:{type:Number,default:null},jobNumber:{type:String,default:null}},computed:{info(){return o(this.kind)},icon(){return this.kind==="REKLA"?"regular-exclamation-circle":"regular-repeat"},label(){return this.counter?`${this.info.label} ${this.counter}`:this.info.label},title(){const i={label:this.info.label,code:this.kind,counter:this.counter||""},e=this.counter?this.counter===2?1:2:0,n={REKLA:"chipHelpComplaint",ND:"chipHelpReprint"}[this.kind]||"chipHelpOwn",t=this.$tc(`ld-opus.kind.${n}`,e,i);return this.jobNumber?`${t} ${this.$tc("ld-opus.kind.chipHelpNumber",0,{number:this.jobNumber})}`:t}},created(){this.kind&&l()}};export{p as default};
