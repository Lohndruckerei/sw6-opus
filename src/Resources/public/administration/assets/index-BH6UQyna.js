const o={template:`
<div class="ldd-token-editor" :class="lddDesignClass">
    <textarea
        ref="field"
        class="ldd-token-editor__field"
        :rows="rows"
        :value="modelValue"
        :disabled="disabled"
        @input="$emit('update:modelValue', $event.target.value)"
    ></textarea>
    <div v-if="tokens.length" class="ldd-token-editor__tokens" role="group" :aria-label="$tc('ldd-design.tokenEditor.tokens')">
        <button
            v-for="token in tokens"
            :key="token.key"
            type="button"
            class="ldd-token-editor__chip"
            :disabled="disabled"
            :title="token.example || ''"
            @click="insert(token)"
        >{{ token.label || token.key }}</button>
    </div>
    <div class="ldd-token-editor__preview">
        <b class="ldd-token-editor__preview-title">{{ $tc('ldd-design.tokenEditor.preview') }}</b>
        <div class="ldd-token-editor__preview-text">{{ preview }}</div>
    </div>
</div>`,mixins:[Shopware.Mixin.getByName("ldd-design")],emits:["update:modelValue"],props:{modelValue:{type:String,default:""},tokens:{type:Array,default:()=>[]},rows:{type:Number,default:8},disabled:{type:Boolean,default:!1}},computed:{preview(){const d=Object.fromEntries(this.tokens.map(e=>[e.key,e.example??`{${e.key}}`]));return String(this.modelValue||"").replace(/\{(\w+)\}/g,(e,t)=>t in d?d[t]:e)}},methods:{insert(d){const e=this.$refs.field,t=`{${d.key}}`,l=this.modelValue||"",i=e?e.selectionStart:l.length,s=e?e.selectionEnd:l.length;this.$emit("update:modelValue",l.slice(0,i)+t+l.slice(s)),this.$nextTick(()=>{e&&(e.focus(),e.setSelectionRange(i+t.length,i+t.length))})}}};export{o as default};
