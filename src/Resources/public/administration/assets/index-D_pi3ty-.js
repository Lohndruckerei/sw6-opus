import{h as t}from"./help-CEap9YvL.js";const s={template:`
<div class="ldd-info-card">
    <mt-banner
        v-if="shown"
        variant="info"
        icon="regular-lightbulb"
        :title="title"
        :closable="!lddHelpMode"
        @close="setOpen(false)"
    >
        <slot />
    </mt-banner>
    <button v-else type="button" class="ldd-info-card__reopen" @click="setOpen(true)">
        <mt-icon name="regular-question-circle" size="14px" />
        {{ $tc('ldd-design.infoCard.show') }}
    </button>
</div>`,props:{name:{type:String,required:!0},title:{type:String,required:!0},startClosed:{type:Boolean,default:!1}},mixins:[t],data(){return{open:!0}},computed:{shown(){return this.open||this.lddHelpMode},storageKey(){return`ld-opus.info.${this.name}`}},created(){try{const e=window.localStorage.getItem(this.storageKey);this.open=e===null?!this.startClosed:e==="open",e===null&&!this.startClosed&&window.localStorage.setItem(this.storageKey,"closed")}catch{this.open=!0}},methods:{setOpen(e){this.open=e;try{window.localStorage.setItem(this.storageKey,e?"open":"closed")}catch{}}}};export{s as default};
