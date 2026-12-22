import{g as s,u as l}from"./urgency-OvbAX5r0.js";import"./ld-opus-Cauu2gk9.js";const n={template:`
<span
    v-if="show"
    class="ldd-urgency-chip"
    :class="['is--' + level, { 'is--pulse': level === 'red' }]"
    :title="help"
>
    <mt-icon class="ldd-urgency-chip__icon" name="regular-hourglass" size="12px" />
    <span class="ldd-urgency-chip__label">{{ label }}</span>
</span>`,props:{days:{type:[Number,String],required:!1,default:null},due:{type:[String,Date],required:!1,default:null},quiet:{type:Boolean,required:!1,default:!1}},computed:{level(){return l({days:this.days,due:this.due})},booked(){return this.days===null||this.days===""?null:Number(this.days)},show(){return this.booked===null&&this.due===null?!1:!(this.quiet&&this.level==="none")},label(){if(this.booked===null||Number.isNaN(this.booked))return this.dueText;const e=new Intl.NumberFormat(void 0,{maximumFractionDigits:1}).format(this.booked),t=this.$t("ldd-design.urgency.days",{days:e});return this.booked<=.5?this.$t("ldd-design.urgency.express",{text:t}):t},left(){return s(this.due)},dueText(){return this.left===null?"":this.left<0?this.$t("ldd-design.urgency.overdue",{days:-this.left}):this.left===0?this.$t("ldd-design.urgency.today"):this.left===1?this.$t("ldd-design.urgency.tomorrow"):this.$t("ldd-design.urgency.inDays",{days:this.left})},help(){const e=[this.$t(`ldd-design.urgency.level.${this.level}`)];return this.dueText&&this.dueText!==this.label&&e.push(this.dueText),e.join(" · ")}}};export{n as default};
