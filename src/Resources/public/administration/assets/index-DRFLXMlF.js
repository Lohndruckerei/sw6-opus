const t={template:`
<div class="ldd-info-card">
    <mt-banner
        v-if="open"
        variant="info"
        icon="regular-lightbulb"
        :title="title"
        closable
        @close="setOpen(false)"
    >
        <slot />
    </mt-banner>
    <button v-else type="button" class="ldd-info-card__reopen" @click="setOpen(true)">
        <mt-icon name="regular-question-circle" size="14px" />
        {{ $tc('ldd-design.infoCard.show') }}
    </button>
</div>`,props:{name:{type:String,required:!0},title:{type:String,required:!0}},data(){return{open:!0}},computed:{storageKey(){return`ld-opus.info.${this.name}`}},created(){try{const e=window.localStorage.getItem(this.storageKey);this.open=e===null||e==="open",e===null&&window.localStorage.setItem(this.storageKey,"closed")}catch{this.open=!0}},methods:{setOpen(e){this.open=e;try{window.localStorage.setItem(this.storageKey,e?"open":"closed")}catch{}}}};export{t as default};
