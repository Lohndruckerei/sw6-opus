const s=e=>encodeURIComponent(String(e??""));function r(e){return(Array.isArray(e)?e:String(e||"").split(/[;,]/)).map(l=>String(l||"").trim()).filter(l=>/^[^\s@]+@[^\s@]+$/.test(l))}function g({to:e,cc:i=null,bcc:l=null,subject:t="",body:m=""}={}){const u=r(e);if(!u.length)return null;const p=`mailto:${u.map(c=>encodeURIComponent(c).replace(/%40/g,"@")).join(",")}`,n=[];r(i).length&&n.push(`cc=${r(i).map(s).join(",")}`),r(l).length&&n.push(`bcc=${r(l).map(s).join(",")}`),t&&n.push(`subject=${s(t)}`);let o=n.length?`${p}?${n.join("&")}`:p;if(m){const c=n.length?"&":"?";let a=String(m).replace(/\r?\n/g,`\r
`),h=s(a);for(;o.length+c.length+5+h.length>1900&&a.length>0&&(a=`${a.slice(0,Math.max(0,a.length-Math.ceil(a.length/10)-1))}…`,h=s(a),a!=="…"););o+=`${c}body=${h}`}return o}function d(e,i="49"){let l=String(e||"").trim();if(!l)return null;l=l.replace(/\(0\)/g,"");let t=l.replace(/[^\d+]/g,"").replace(/(?!^)\+/g,"");return t.startsWith("00")?t=`+${t.slice(2)}`:t.startsWith("0")?t=`+${i}${t.slice(1)}`:!t.startsWith("+")&&t.length>6&&i&&t.startsWith(i)&&(t=`+${t}`),t.replace(/\D/g,"").length>=3?t:null}function b(e,i="49"){const l=d(e,i);return l?`tel:${l}`:null}function f(e,i={}){return String(e||"").replace(/\{(\w+)\}/g,(l,t)=>i[t]??"")}const $={template:`
<span class="ldd-contact" :class="[lddDesignClass, { 'is--compact': compact }]">
    <a
        v-if="show !== 'call'"
        class="ldd-contact__button"
        :class="{ 'is--disabled': !mailHref }"
        :href="mailHref || undefined"
        :aria-disabled="mailHref ? null : 'true'"
        :aria-label="mailLabel"
        v-tooltip="mailTooltip"
        @click="onClick($event, 'mail', mailHref)"
    >
        <mt-icon name="regular-envelope" size="14px" />
        <span v-if="!compact" class="ldd-contact__text">{{ $tc('ldd-design.contact.mail') }}</span>
    </a>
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
</span>`,mixins:[Shopware.Mixin.getByName("ldd-design")],emits:["contact"],props:{email:{type:[String,Array],default:null},phone:{type:String,default:null},name:{type:String,default:""},subject:{type:String,default:""},body:{type:String,default:""},cc:{type:[String,Array],default:null},country:{type:String,default:"49"},compact:{type:Boolean,default:!1},show:{type:String,default:"both",validator:e=>["both","mail","call"].includes(e)}},computed:{values(){return{name:this.name,subject:this.subject}},mailHref(){return g({to:this.email,cc:this.cc,subject:f(this.subject,this.values),body:f(this.body,this.values)})},callHref(){return b(this.phone,this.country)},firstEmail(){return Array.isArray(this.email)?this.email[0]:String(this.email||"").split(/[;,]/)[0].trim()},mailLabel(){return this.mailHref?this.$t("ldd-design.contact.mailTo",{to:this.name||this.firstEmail}):this.$tc("ldd-design.contact.noMail")},callLabel(){return this.callHref?this.$t("ldd-design.contact.callTo",{to:this.name||this.phone,number:d(this.phone,this.country)}):this.$tc("ldd-design.contact.noPhone")},mailTooltip(){return{message:this.mailHref?`${this.mailLabel} (${this.firstEmail})`:this.mailLabel}},callTooltip(){return{message:this.callHref?`${this.callLabel} (${this.phone})`:this.callLabel}}},methods:{onClick(e,i,l){if(!l){e.preventDefault();return}this.$emit("contact",{kind:i,to:i==="mail"?this.firstEmail:d(this.phone,this.country)})}}};export{$ as default};
