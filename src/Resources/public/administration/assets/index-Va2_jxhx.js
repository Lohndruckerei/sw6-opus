import{s as a}from"./setup-api-C2oEXVp3.js";import"./opus-api-Cfru061g.js";import{l}from"./ld-opus-IpYba-sc.js";const{Mixin:u}=Shopware,g={template:`
<section class="lu-station-admin">
    <ldd-info-card name="setup-stations" :title="$tc('ld-opus.setup.stations.infoTitle')">
        {{ $tc('ld-opus.setup.stations.infoText') }}
    </ldd-info-card>

    <div class="lu-setup__actions">
        <mt-button
            v-tooltip="{ message: $tc('ld-opus.setup.noPermission'), disabled: canAdmin }"
            variant="primary"
            :disabled="!canAdmin"
            @click="editing = {}"
        >
            <mt-icon name="regular-plus-circle" size="16px" />
            {{ $tc('ld-opus.setup.stations.create') }}
        </mt-button>
        <mt-button v-if="orderChanged" variant="primary" :disabled="!canAdmin || isSaving" @click="saveOrder">
            {{ $tc('ld-opus.setup.stations.saveOrder') }}
        </mt-button>
        <mt-button v-if="orderChanged" variant="secondary" @click="load">{{ $tc('global.default.cancel') }}</mt-button>
    </div>

    <div v-if="stations.length" class="lu-setup__scroll">
        <table class="lu-setup__table">
            <thead>
                <tr>
                    <th class="lu-setup__order-col">{{ $tc('ld-opus.setup.stations.columnOrder') }}</th>
                    <th>{{ $tc('ld-opus.setup.stations.columnName') }}</th>
                    <th v-if="hasProcesses">{{ $tc('ld-opus.setup.stations.columnProcess') }}</th>
                    <th>{{ $tc('ld-opus.setup.stations.columnRoute') }}</th>
                    <th class="lu-num-inline">{{ $tc('ld-opus.setup.stations.columnCapacity') }}</th>
                    <th>{{ $tc('ld-opus.setup.stations.columnStatus') }}</th>
                    <th class="lu-setup__actions-col"><span class="lu-visually-hidden">{{ $tc('ld-opus.setup.columnActions') }}</span></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="(station, index) in stations" :key="station.id" :class="{ 'is--inactive': !station.active }">
                    <td class="lu-setup__order-col">
                        <button type="button" class="lu-setup__move" :disabled="!canAdmin || index === 0"
                            :aria-label="$tc('ld-opus.setup.stations.moveUp', 0, { name: station.name })" @click="move(index, -1)">
                            <mt-icon name="regular-chevron-up-s" size="14px" />
                        </button>
                        <button type="button" class="lu-setup__move" :disabled="!canAdmin || index === stations.length - 1"
                            :aria-label="$tc('ld-opus.setup.stations.moveDown', 0, { name: station.name })" @click="move(index, 1)">
                            <mt-icon name="regular-chevron-down-s" size="14px" />
                        </button>
                    </td>
                    <td>
                        <div class="ldd-namecell">
                            <span class="ldd-sicon" :class="{ 'is--off': !station.active }"><mt-icon :name="station.icon || 'regular-cog'" size="18px" /></span>
                            <div>
                                <a href="#" @click.prevent="editing = station">{{ station.name }}</a>
                                <small>{{ station.shortName }}</small>
                            </div>
                        </div>
                    </td>
                    <td v-if="hasProcesses">
                        <template v-if="processOf(station)">
                            <ldd-chip
                                :color="processOf(station).active ? 'c1' : 'c4'"
                                :icon="processOf(station).defaultStationId === station.id ? 'regular-star' : 'regular-list'"
                                :label="processOf(station).label"
                                :title="processOf(station).defaultStationId === station.id ? $tc('ld-opus.setup.processes.isDefault') : null"
                            />
                            <small v-if="settingSummary(station)" class="ldd-muted lu-station-admin__caps">{{ settingSummary(station) }}</small>
                        </template>
                        <span v-else class="ldd-muted">–</span>
                    </td>
                    <td>
                        <!-- ab 0.7 aus dem Prozess (mode, defaultStationId); inDefaultRoute ist dort abgeleitet und nur bei der
                             Standardstation eines Pflichtprozesses true, Vertrag README 0.7 -->
                        <template v-if="hasProcesses && processOf(station)">
                            <ldd-chip v-if="processOf(station).mode === 'required'" color="c1" icon="regular-list"
                                :label="$tc('ld-opus.setup.processes.modes.required')" :title="$tc('ld-opus.setup.stations.requiredTitle')" />
                            <ldd-chip v-else color="c3" icon="regular-sliders-v"
                                :label="$tc('ld-opus.setup.processes.modes.rule')" :title="$tc('ld-opus.setup.stations.ruleTitle')" />
                            <ldd-chip v-if="processOf(station).defaultStationId === station.id" color="c1" icon="regular-star"
                                :label="$tc('ld-opus.setup.stations.isDefault')" :title="$tc('ld-opus.setup.stations.isDefaultTitle')" />
                        </template>
                        <template v-else>
                            <ldd-chip v-if="station.inDefaultRoute !== false" color="c1" icon="regular-list" :label="$tc('ld-opus.setup.stations.defaultRoute')" />
                            <ldd-chip v-else color="c3" icon="regular-sliders-v" :label="$tc('ld-opus.setup.stations.byRule')" />
                        </template>
                        <ldd-chip v-if="station.dataCheck" color="c2" icon="regular-search" :label="$tc('ld-opus.setup.stations.dataCheck')" />
                        <ldd-chip v-if="station.shipping" color="c1" icon="regular-truck" :label="$tc('ld-opus.setup.stations.shipping')"
                            :title="$tc('ld-opus.setup.stations.shippingTitle')" />
                    </td>
                    <td class="lu-num-inline">{{ station.capacity || '–' }}</td>
                    <td>
                        <ldd-status :state="station.active ? 'ok' : 'off'" :label="$tc(station.active ? 'ld-opus.setup.active' : 'ld-opus.setup.inactive')" />
                    </td>
                    <td class="lu-setup__actions-col">
                        <sw-context-button>
                            <sw-context-menu-item @click="editing = station">
                                {{ $tc(canAdmin ? 'ld-opus.setup.edit' : 'ld-opus.setup.view') }}
                            </sw-context-menu-item>
                            <sw-context-menu-item @click="logFor = station">{{ $tc('ld-opus.setup.history') }}</sw-context-menu-item>
                            <sw-context-menu-item
                                v-tooltip="{ message: deleteHint(station), disabled: canAdmin && !station.inUse }"
                                variant="danger"
                                :disabled="!canAdmin || station.inUse"
                                @click="deleting = station"
                            >
                                {{ $tc('ld-opus.setup.delete') }}
                            </sw-context-menu-item>
                        </sw-context-button>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

    <mt-empty-state
        v-else-if="!isLoading"
        :headline="$tc('ld-opus.workspace.noStationsTitle')"
        :description="$tc('ld-opus.setup.stations.emptyText')"
        icon="regular-layer-group"
        :button-text="canAdmin ? $tc('ld-opus.setup.stations.create') : null"
        @button-click="editing = {}"
    />

    <div v-if="editing">
        <lu-station-modal
            :station="editing"
            :can-admin="canAdmin"
            :processes="hasProcesses ? processes : []"
            :setting-types="settingTypes"
            @close="editing = null"
            @saved="onSaved"
        />
    </div>

    <div v-if="deleting">
        <sw-modal class="lu-modal" :class="lddDesignClass" :title="$tc('ld-opus.setup.stations.deleteTitle', 0, { name: deleting.name })" variant="small" @modal-close="deleting = null">
            <p>{{ $tc('ld-opus.setup.stations.deleteText') }}</p>
            <template #modal-footer>
                <mt-button variant="secondary" size="small" @click="deleting = null">{{ $tc('global.default.cancel') }}</mt-button>
                <mt-button variant="critical" size="small" :disabled="isSaving" @click="remove">{{ $tc('ld-opus.setup.stations.deleteButton') }}</mt-button>
            </template>
        </sw-modal>
    </div>

    <div v-if="logFor">
        <sw-modal class="lu-modal" :class="lddDesignClass" :title="$tc('ld-opus.setup.historyTitle', 0, { name: logFor.name })" @modal-close="logFor = null">
            <lu-change-log kind="station" :item-id="logFor.id" />
            <template #modal-footer>
                <mt-button variant="secondary" size="small" @click="logFor = null">{{ $tc('ld-opus.setup.close') }}</mt-button>
            </template>
        </sw-modal>
    </div>
</section>`,mixins:[u.getByName("notification"),Shopware.Mixin.getByName("ldd-design")],emits:["changed"],props:{canAdmin:{type:Boolean,default:!1}},data(){return{stations:[],processes:[],settingTypes:[],savedOrder:[],isLoading:!1,isSaving:!1,editing:null,deleting:null,logFor:null}},computed:{hasProcesses(){return this.stations.some(t=>t.processId)&&this.processes.length>0},orderChanged(){return this.stations.map(t=>t.id).join()!==this.savedOrder.join()}},created(){this.load()},methods:{async load(){this.isLoading=!0;try{const[{stations:t},e,i]=await Promise.all([a.stations(),a.processes().catch(()=>({processes:[]})),a.settingTypes().catch(()=>({settingTypes:[]}))]);this.stations=t,this.processes=e.processes,this.settingTypes=i.settingTypes,this.savedOrder=t.map(s=>s.id)}catch(t){this.createNotificationError({message:l(t).detail||this.$tc("ld-opus.errors.load")})}finally{this.isLoading=!1}},processOf(t){return this.processes.find(e=>e.id===t.processId)||null},settingSummary(t){return Object.entries(t.capabilities||{}).map(([e,i])=>{const s=this.settingTypes.find(o=>o.key===e),n=(s==null?void 0:s.label)||e;if(i.values)return`${n}: ${i.values.map(o=>{var d;return((d=s==null?void 0:s.options.find(r=>r.key===o))==null?void 0:d.label)||o}).join(", ")}`;if("supported"in i)return`${n}: ${this.$tc(i.supported?"ld-opus.setup.stations.boolYes":"ld-opus.setup.stations.boolNo")}`;const c=s!=null&&s.unit?` ${s.unit}`:"";return`${n}: ${i.min??"…"}–${i.max??"…"}${c}`}).join(" · ")},move(t,e){const i=[...this.stations],[s]=i.splice(t,1);i.splice(t+e,0,s),this.stations=i},async saveOrder(){this.isSaving=!0;try{const{stations:t}=await a.orderStations(this.stations.map(e=>e.id));this.stations=t,this.savedOrder=t.map(e=>e.id),this.createNotificationSuccess({message:this.$tc("ld-opus.setup.stations.orderSaved")}),this.$emit("changed")}catch(t){this.createNotificationError({message:l(t).detail||this.$tc("ld-opus.errors.action")})}finally{this.isSaving=!1}},deleteHint(t){return this.canAdmin?t.inUse?this.$tc("ld-opus.setup.stations.inUseHint"):"":this.$tc("ld-opus.setup.noPermission")},async remove(){const t=this.deleting;this.isSaving=!0;try{await a.deleteStation(t.id),this.createNotificationSuccess({message:this.$tc("ld-opus.setup.stations.deleted",0,{name:t.name})}),this.deleting=null,this.$emit("changed"),this.load()}catch(e){this.deleting=null;const{status:i,detail:s}=l(e);(i===409?this.createNotificationWarning:this.createNotificationError)({message:s||this.$tc("ld-opus.errors.action")}),this.load()}finally{this.isSaving=!1}},onSaved(){this.editing=null,this.$emit("changed"),this.load()}}};export{g as default};
