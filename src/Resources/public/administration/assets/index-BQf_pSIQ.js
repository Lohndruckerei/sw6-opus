const c=t=>encodeURIComponent(String(t??""));function u(t){return(Array.isArray(t)?t:String(t||"").split(/[;,]/)).map(n=>String(n||"").trim()).filter(n=>/^[^\s@]+@[^\s@]+$/.test(n))}function f({to:t,cc:e=null,bcc:n=null,subject:l="",body:i=""}={}){const o=u(t);if(!o.length)return null;const r=`mailto:${o.map(d=>encodeURIComponent(d).replace(/%40/g,"@")).join(",")}`,a=[];u(e).length&&a.push(`cc=${u(e).map(c).join(",")}`),u(n).length&&a.push(`bcc=${u(n).map(c).join(",")}`),l&&a.push(`subject=${c(l)}`);let h=a.length?`${r}?${a.join("&")}`:r;if(i){const d=a.length?"&":"?";let s=String(i).replace(/\r?\n/g,`\r
`),m=c(s);for(;h.length+d.length+5+m.length>1900&&s.length>0&&(s=`${s.slice(0,Math.max(0,s.length-Math.ceil(s.length/10)-1))}…`,m=c(s),s!=="…"););h+=`${d}body=${m}`}return h}function p(t,e="49"){let n=String(t||"").trim();if(!n)return null;n=n.replace(/\(0\)/g,"");let l=n.replace(/[^\d+]/g,"").replace(/(?!^)\+/g,"");return l.startsWith("00")?l=`+${l.slice(2)}`:l.startsWith("0")?l=`+${e}${l.slice(1)}`:!l.startsWith("+")&&l.length>6&&e&&l.startsWith(e)&&(l=`+${l}`),l.replace(/\D/g,"").length>=3?l:null}function b(t,e="49"){const n=p(t,e);return n?`tel:${n}`:null}function g(t,e={}){return String(t||"").replace(/\{(\w+)\}/g,(n,l)=>e[l]??"")}const y=1800;function $({to:t,cc:e=null,bcc:n=null,subject:l="",body:i=""}={}){const o=f({to:t,cc:e,bcc:n,subject:l,body:i});if(!o||!i)return{href:o,clipboard:null};const r=f({to:t,cc:e,bcc:n,subject:l,body:""}),a=r+(r.includes("?")?"&":"?")+`body=${c(String(i).replace(/\r?\n/g,`\r
`))}`;return a.length<=y?{href:a,clipboard:null}:{href:r,clipboard:String(i)}}const v={template:`
<span class="ldd-contact" :class="[lddDesignClass, { 'is--compact': compact }]">
    <span v-if="show !== 'call'" class="ldd-contact__mail">
        <a
            class="ldd-contact__button"
            :class="{ 'is--disabled': !mailHref }"
            :href="hasTemplates ? undefined : (mailHref || undefined)"
            :role="hasTemplates ? 'button' : null"
            :aria-haspopup="hasTemplates ? 'menu' : null"
            :aria-expanded="hasTemplates ? (menuOpen ? 'true' : 'false') : null"
            :aria-disabled="mailHref ? null : 'true'"
            :aria-label="mailLabel"
            v-tooltip="mailTooltip"
            @click="onMailClick($event)"
        >
            <mt-icon name="regular-envelope" size="14px" />
            <span v-if="!compact" class="ldd-contact__text">{{ $tc('ldd-design.contact.mail') }}</span>
            <mt-icon v-if="hasTemplates && mailHref" name="regular-chevron-down-xs" size="10px" />
        </a>
        <div v-if="menuOpen" class="ldd-contact__menu" role="menu">
            <button type="button" role="menuitem" class="ldd-contact__menu-item" @click="send(null)">{{ $tc('ldd-design.contact.withoutText') }}</button>
            <button
                v-for="template in templates"
                :key="template.key"
                type="button"
                role="menuitem"
                class="ldd-contact__menu-item"
                @click="send(template)"
            >{{ template.label }}</button>
        </div>
    </span>
    <a
        v-if="show !== 'mail'"
        class="ldd-contact__button"
        :class="{ 'is--disabled': !callHref }"
        :href="callHref || undefined"
        :aria-disabled="callHref ? null : 'true'"
        :aria-label="callLabel"
        v-tooltip="callTooltip"
        @click="onClick($event, 'call', callHref)"
    >
        <mt-icon name="regular-phone" size="14px" />
        <span v-if="!compact" class="ldd-contact__text">{{ $tc('ldd-design.contact.call') }}</span>
    </a>
</span>`,mixins:[Shopware.Mixin.getByName("ldd-design")],emits:["contact"],props:{email:{type:[String,Array],default:null},phone:{type:String,default:null},name:{type:String,default:""},subject:{type:String,default:""},body:{type:String,default:""},cc:{type:[String,Array],default:null},templates:{type:Array,default:()=>[]},country:{type:String,default:"49"},compact:{type:Boolean,default:!1},show:{type:String,default:"both",validator:t=>["both","mail","call"].includes(t)}},data(){return{menuOpen:!1}},computed:{hasTemplates(){return this.templates.length>0},values(){return{name:this.name,subject:this.subject}},plan(){return this.planFor(null)},mailHref(){return this.plan.href},callHref(){return b(this.phone,this.country)},firstEmail(){return Array.isArray(this.email)?this.email[0]:String(this.email||"").split(/[;,]/)[0].trim()},mailLabel(){return this.mailHref?this.$t("ldd-design.contact.mailTo",{to:this.name||this.firstEmail}):this.$tc("ldd-design.contact.noMail")},callLabel(){return this.callHref?this.$t("ldd-design.contact.callTo",{to:this.name||this.phone,number:p(this.phone,this.country)}):this.$tc("ldd-design.contact.noPhone")},mailTooltip(){return{message:this.mailHref?`${this.mailLabel} (${this.firstEmail})`:this.mailLabel}},callTooltip(){return{message:this.callHref?`${this.callLabel} (${this.phone})`:this.callLabel}}},created(){document.addEventListener("click",this.onDocumentClick),document.addEventListener("keydown",this.onKeydown)},beforeUnmount(){document.removeEventListener("click",this.onDocumentClick),document.removeEventListener("keydown",this.onKeydown)},methods:{planFor(t){const e=g(t&&t.subject?t.subject:this.subject,this.values),n=t?t.body:g(this.body,this.values);return $({to:this.email,cc:this.cc,subject:e,body:n})},onMailClick(t){if(t.preventDefault(),!!this.mailHref){if(this.hasTemplates){this.menuOpen=!this.menuOpen;return}this.send(null)}},send(t){var n,l,i;this.menuOpen=!1;const e=this.planFor(t);e.href&&(e.clipboard&&(Promise.resolve((n=navigator.clipboard)==null?void 0:n.writeText(e.clipboard)).catch(()=>null),(i=(l=Shopware.Store.get("notification"))==null?void 0:l.createNotification)==null||i.call(l,{variant:"info",message:this.$tc("ldd-design.contact.clipboard")})),this.$emit("contact",{kind:"mail",to:this.firstEmail,template:t?t.key:null}),window.location.href=e.href)},onDocumentClick(t){var e,n;this.menuOpen&&!((n=(e=t.target)==null?void 0:e.closest)!=null&&n.call(e,".ldd-contact__mail"))&&(this.menuOpen=!1)},onKeydown(t){t.key==="Escape"&&(this.menuOpen=!1)},onClick(t,e,n){if(!n){t.preventDefault();return}this.$emit("contact",{kind:e,to:e==="mail"?this.firstEmail:p(this.phone,this.country)})}}};export{v as default};
