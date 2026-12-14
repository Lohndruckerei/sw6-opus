import{T as r}from"./ld-opus-xwA5Hlfg.js";const o={template:`
<ldd-chip
    :label="label"
    :color="config.color"
    :icon="config.icon"
    :title="title"
/>`,props:{transport:{type:String,required:!0},title:{type:String,required:!1,default:null}},computed:{config(){return r[this.transport]??{color:"c4",icon:"regular-plug"}},label(){const t=`ldd-design.transports.${this.transport}`;return this.$te(t)?this.$tc(t):this.transport}}};export{o as default};
