import{l,j as o}from"./job-kinds-Cmd1-9Go.js";import{c as s}from"./constants-DYNisPPG.js";import"./ld-opus-Cauu2gk9.js";import"./opus-api-BUSCD-Ik.js";const u={template:`
<span
    v-if="kind"
    class="ldd-chip lu-kind-chip"
    :class="toneClass"
    :style="{ '--ldd-t': info.color }"
    :title="title"
>
    <mt-icon class="ldd-chip__icon" :name="icon" size="12px" />
    <span class="ldd-chip__label">{{ label }}</span>
</span>`,props:{kind:{type:String,default:null},counter:{type:Number,default:null},jobNumber:{type:String,default:null}},computed:{info(){return o(this.kind)},toneClass(){const t=s(this.info.color);return t?`is--${t}-color`:null},icon(){return this.kind==="REKLA"?"regular-exclamation-circle":"regular-repeat"},label(){return this.counter?`${this.info.label} ${this.counter}`:this.info.label},title(){const t={label:this.info.label,code:this.kind,counter:this.counter||""},e=this.counter?this.counter===2?1:2:0,n={REKLA:"chipHelpComplaint",ND:"chipHelpReprint"}[this.kind]||"chipHelpOwn",i=this.$tc(`ld-opus.kind.${n}`,e,t);return this.jobNumber?`${i} ${this.$tc("ld-opus.kind.chipHelpNumber",0,{number:this.jobNumber})}`:i}},created(){this.kind&&l()}};export{u as default};
