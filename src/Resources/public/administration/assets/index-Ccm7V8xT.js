import{h as e}from"./help-CEap9YvL.js";const i={template:`
<aside v-if="lddHelpMode" class="ldd-help-hint" role="note">
    <mt-icon name="regular-lightbulb" size="16px" />
    <div class="ldd-help-hint__body">
        <b class="ldd-help-hint__title">{{ title || $tc('ldd-design.help.hintTitle') }}</b>
        <div class="ldd-help-hint__text"><slot /></div>
    </div>
</aside>`,mixins:[e],props:{title:{type:String,required:!1,default:""}}};export{i as default};
