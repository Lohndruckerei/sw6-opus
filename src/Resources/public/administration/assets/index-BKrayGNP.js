import{l as t,j as n}from"./job-kinds-BldxZ_Am.js";import"./opus-api-B6nvwNPL.js";import"./ld-opus-Bg_X8z5f.js";const o={template:`
<span
    v-if="kind"
    class="lu-chip lu-kind-chip"
    :style="{ '--lu-t': info.color }"
    :title="title"
>
    <mt-icon class="lu-chip__icon" :name="icon" size="12px" />
    <span class="lu-chip__label">{{ label }}</span>
</span>`,props:{kind:{type:String,default:null},counter:{type:Number,default:null},jobNumber:{type:String,default:null}},computed:{info(){return n(this.kind)},icon(){return this.kind==="REKLA"?"regular-exclamation-circle":"regular-repeat"},label(){return this.counter?`${this.info.label} ${this.counter}`:this.info.label},title(){const i={label:this.info.label,code:this.kind,n:this.counter||1,number:this.jobNumber||""};return this.kind==="REKLA"?this.$tc("ld-opus.kind.chipHelpComplaint",this.counter||1,i):this.$tc(this.kind==="ND"?"ld-opus.kind.chipHelpReprint":"ld-opus.kind.chipHelpOwn",this.counter||1,i)}},created(){this.kind&&t()}};export{o as default};
