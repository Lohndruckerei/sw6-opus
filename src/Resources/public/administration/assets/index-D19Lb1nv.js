const e={template:`
<div class="ldd-view-note" :class="{ 'is--inline': inline }" role="note">
    <mt-icon name="regular-eye" size="16px" class="ldd-view-note__icon" />
    <span class="ldd-view-note__text">{{ text }}</span>
</div>`,props:{who:{type:String,default:""},station:{type:String,default:""},action:{type:String,default:""},subject:{type:String,default:""},sentence:{type:String,default:""},inline:{type:Boolean,default:!1}},computed:{text(){if(this.sentence)return this.sentence;if(this.subject&&this.who)return this.$tc("ldd-design.viewNote.missing",0,{subject:this.subject,who:this.who});if(this.action&&this.who)return this.$tc("ldd-design.viewNote.onlyAction",0,{who:this.who,action:this.action});const t=this.station?this.$tc("ldd-design.viewNote.station",0,{station:this.station}):this.$tc("ldd-design.viewNote.generic",0);return this.who?`${t} ${this.$tc("ldd-design.viewNote.who",0,{who:this.who})}`:t}}};export{e as default};
