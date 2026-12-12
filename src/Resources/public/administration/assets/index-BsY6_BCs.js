const t={template:`
<div v-if="isAdmin" class="ldd-design-switch" role="group" :aria-label="$tc('ldd-design.marker.title')">
    <button
        v-tooltip.bottom="{ message: $tc('ldd-design.marker.toggleTitle'), appearance: 'light' }"
        type="button"
        class="ldd-design-switch__option ldd-design-switch__marker"
        :class="{ 'is--active': markerActive }"
        :aria-pressed="markerActive ? 'true' : 'false'"
        @click="toggleMarker"
    >
        {{ $tc('ldd-design.marker.toggle') }}
    </button>
</div>`,data(){var e;return{markerActive:((e=window.ldAdminMarker)==null?void 0:e.active)??!1,markerOff:null}},computed:{isAdmin(){var r;return!!Shopware.Store.get("session").currentUser&&((r=Shopware.Service("acl"))==null?void 0:r.isAdmin())===!0}},created(){var e;this.markerOff=((e=window.ldAdminMarker)==null?void 0:e.onChange(r=>{this.markerActive=r}))??null},unmounted(){var e;(e=this.markerOff)==null||e.call(this)},methods:{toggleMarker(){var e;(e=window.ldAdminMarker)==null||e.toggle()}}};export{t as default};
