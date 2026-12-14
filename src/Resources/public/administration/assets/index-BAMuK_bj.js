import{S as s,a}from"./ld-opus-B_RaFRsA.js";const n={template:`
<span
    class="ldd-status"
    :class="'ldd-status--' + state"
>
    <mt-icon
        class="ldd-status__icon"
        :name="icon"
        size="11px"
    />
    <span>{{ label }}</span>
</span>`,props:{state:{type:String,required:!0,validator:t=>a.includes(t)},label:{type:String,required:!0}},computed:{icon(){return s[this.state]}}};export{n as default};
