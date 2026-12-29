import{s as i}from"./setup-api-C2oEXVp3.js";import"./opus-api-Cfru061g.js";import{l}from"./ld-opus-IpYba-sc.js";const{Mixin:a}=Shopware,r={template:`
<section class="lu-process-list">
    <ldd-info-card name="setup-processes" :title="$tc('ld-opus.setup.processes.infoTitle')">
        {{ $tc('ld-opus.setup.processes.infoText') }}
    </ldd-info-card>

    <div class="lu-setup__actions">
        <mt-button
            v-tooltip="{ message: $tc('ld-opus.setup.noPermission'), disabled: canAdmin }"
            variant="primary"
            :disabled="!canAdmin"
            @click="editing = {}"
        >
            <mt-icon name="regular-plus-circle" size="16px" />
            {{ $tc('ld-opus.setup.processes.create') }}
        </mt-button>
        <mt-button v-if="orderChanged" variant="primary" :disabled="!canAdmin || isSaving" @click="saveOrder">
            {{ $tc('ld-opus.setup.processes.saveOrder') }}
        </mt-button>
        <mt-button v-if="orderChanged" variant="secondary" @click="load">{{ $tc('global.default.cancel') }}</mt-button>
        <span v-if="orderChanged" class="ldd-muted">{{ $tc('ld-opus.setup.processes.orderHint') }}</span>
    </div>

    <div v-if="processes.length" class="lu-setup__scroll">
        <table class="lu-setup__table">
            <thead>
                <tr>
                    <th class="lu-setup__order-col">{{ $tc('ld-opus.setup.stations.columnOrder') }}</th>
                    <th>{{ $tc('ld-opus.setup.processes.columnName') }}</th>
                    <th>{{ $tc('ld-opus.setup.processes.columnMode') }}</th>
                    <th>{{ $tc('ld-opus.setup.processes.columnStations') }}</th>
                    <th>{{ $tc('ld-opus.setup.stations.columnStatus') }}</th>
                    <th class="lu-setup__actions-col"><span class="lu-visually-hidden">{{ $tc('ld-opus.setup.columnActions') }}</span></th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="(process, index) in processes"
                    :key="process.id"
                    :class="{ 'is--inactive': !process.active, 'is--dragging': dragIndex === index }"
                    :draggable="canAdmin"
                    @dragstart="dragIndex = index"
                    @dragover.prevent="dragOver(index)"
                    @dragend="dragIndex = null"
                >
                    <td class="lu-setup__order-col">
                        <span v-if="canAdmin" class="lu-process-list__grip" :title="$tc('ld-opus.setup.processes.dragHint')">
                            <mt-icon name="regular-grip-vertical" size="14px" />
                        </span>
                        <button type="button" class="lu-setup__move" :disabled="!canAdmin || index === 0"
                            :aria-label="$tc('ld-opus.setup.stations.moveUp', 0, { name: process.label })" @click="move(index, -1)">
                            <mt-icon name="regular-chevron-up-s" size="14px" />
                        </button>
                        <button type="button" class="lu-setup__move" :disabled="!canAdmin || index === processes.length - 1"
                            :aria-label="$tc('ld-opus.setup.stations.moveDown', 0, { name: process.label })" @click="move(index, 1)">
                            <mt-icon name="regular-chevron-down-s" size="14px" />
                        </button>
                    </td>
                    <td>
                        <div class="ldd-namecell">
                            <span class="ldd-sicon" :class="{ 'is--off': !process.active }"><mt-icon name="regular-list" size="18px" /></span>
                            <div>
                                <a href="#" @click.prevent="editing = process">{{ process.label }}</a>
                                <small>{{ defaultText(process) }}</small>
                            </div>
                        </div>
                    </td>
                    <td>
                        <ldd-chip v-if="process.mode === 'required'" color="c1" icon="regular-list" :label="$tc('ld-opus.setup.processes.modes.required')" />
                        <ldd-chip v-else color="c3" icon="regular-sliders-v" :label="$tc('ld-opus.setup.processes.modes.rule')" />
                        <ldd-chip v-if="process.checklist && process.checklist.length" :color="process.checklistRequired === false ? 'c4' : 'c1'" icon="regular-check-square"
                            :label="$tc('ld-opus.checklist.chipProcess', process.checklist.length, { n: process.checklist.length })"
                            :title="$tc(process.checklistRequired === false ? 'ld-opus.checklist.chipHelpOptional' : 'ld-opus.checklist.chipHelpRequired')" />
                    </td>
                    <td>
                        <ldd-chip
                            v-for="station in stationsOf(process)"
                            :key="station.id"
                            :color="station.color || 'c1'"
                            :icon="station.id === process.defaultStationId ? 'regular-star' : (station.icon || 'regular-cog')"
                            :label="station.active === false ? $tc('ld-opus.setup.stations.inactiveStation', 0, { name: station.name }) : station.name"
                            :title="station.id === process.defaultStationId ? $tc('ld-opus.setup.processes.isDefault') : null"
                        />
                        <span v-if="!process.stationIds.length" class="ldd-muted">{{ $tc('ld-opus.setup.processes.noStations') }}</span>
                    </td>
                    <td>
                        <ldd-status v-if="!process.active" state="off" :label="$tc('ld-opus.setup.inactive')" />
                        <ldd-status v-else-if="process.counts && process.counts.withoutStation"
                            state="warn" :label="$tc('ld-opus.setup.processes.withoutStation', process.counts.withoutStation, { n: process.counts.withoutStation })" />
                        <ldd-status v-else-if="!activeStations(process).length" state="warn" :label="$tc('ld-opus.setup.processes.noActiveStation')" />
                        <ldd-status v-else state="ok" :label="$tc('ld-opus.setup.active')" />
                    </td>
                    <td class="lu-setup__actions-col">
                        <sw-context-button>
                            <sw-context-menu-item @click="editing = process">
                                {{ $tc(canAdmin ? 'ld-opus.setup.edit' : 'ld-opus.setup.view') }}
                            </sw-context-menu-item>
                            <sw-context-menu-item @click="logFor = process">{{ $tc('ld-opus.setup.history') }}</sw-context-menu-item>
                            <sw-context-menu-item
                                v-tooltip="{ message: deleteHint(process), disabled: canAdmin && !process.inUse }"
                                variant="danger"
                                :disabled="!canAdmin || process.inUse"
                                @click="deleting = process"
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
        :headline="$tc('ld-opus.setup.processes.emptyTitle')"
        :description="$tc('ld-opus.setup.processes.emptyText')"
        icon="regular-list"
        :button-text="canAdmin ? $tc('ld-opus.setup.processes.create') : null"
        @button-click="editing = {}"
    />

    <div v-if="editing">
        <lu-process-modal
            :process="editing"
            :stations="stationsOf(editing)"
            :processes="processes"
            :can-admin="canAdmin"
            @close="editing = null"
            @saved="onSaved"
        />
    </div>

    <div v-if="deleting">
        <sw-modal class="lu-modal" :class="lddDesignClass" :title="$tc('ld-opus.setup.processes.deleteTitle', 0, { name: deleting.label })" variant="small" @modal-close="deleting = null">
            <p>{{ $tc('ld-opus.setup.processes.deleteText') }}</p>
            <template #modal-footer>
                <mt-button variant="secondary" size="small" @click="deleting = null">{{ $tc('global.default.cancel') }}</mt-button>
                <mt-button variant="critical" size="small" :disabled="isSaving" @click="remove">{{ $tc('ld-opus.setup.processes.deleteButton') }}</mt-button>
            </template>
        </sw-modal>
    </div>

    <div v-if="logFor">
        <sw-modal class="lu-modal" :class="lddDesignClass" :title="$tc('ld-opus.setup.historyTitle', 0, { name: logFor.label })" @modal-close="logFor = null">
            <lu-change-log kind="process" :item-id="logFor.id" />
            <template #modal-footer>
                <mt-button variant="secondary" size="small" @click="logFor = null">{{ $tc('ld-opus.setup.close') }}</mt-button>
            </template>
        </sw-modal>
    </div>
</section>`,mixins:[a.getByName("notification"),Shopware.Mixin.getByName("ldd-design")],emits:["changed"],props:{canAdmin:{type:Boolean,default:!1}},data(){return{processes:[],stations:[],savedOrder:[],isLoading:!1,isSaving:!1,editing:null,deleting:null,logFor:null,dragIndex:null}},computed:{orderChanged(){return this.processes.map(s=>s.id).join()!==this.savedOrder.join()}},created(){this.load()},methods:{async load(){this.isLoading=!0;try{const[{processes:s},{stations:e}]=await Promise.all([i.processes(),i.stations()]);this.processes=s,this.stations=e,this.savedOrder=s.map(t=>t.id)}catch(s){this.createNotificationError({message:l(s).detail||this.$tc("ld-opus.errors.load")})}finally{this.isLoading=!1}},stationsOf(s){const e=s.stationIds||[];return this.stations.filter(t=>e.includes(t.id))},activeStations(s){return this.stationsOf(s).filter(e=>e.active!==!1)},defaultText(s){const e=this.stations.find(t=>t.id===s.defaultStationId);return e?this.$tc("ld-opus.setup.processes.defaultStation",0,{name:e.name}):this.$tc(s.stationIds.length>1?"ld-opus.setup.processes.noDefaultMany":"ld-opus.setup.processes.noDefault")},move(s,e){const t=[...this.processes],[o]=t.splice(s,1);t.splice(s+e,0,o),this.processes=t},dragOver(s){this.dragIndex===null||this.dragIndex===s||(this.move(this.dragIndex,s-this.dragIndex),this.dragIndex=s)},async saveOrder(){this.isSaving=!0;try{const{processes:s}=await i.orderProcesses(this.processes.map(e=>e.id));this.processes=s,this.savedOrder=s.map(e=>e.id),this.createNotificationSuccess({message:this.$tc("ld-opus.setup.processes.orderSaved")}),this.$emit("changed")}catch(s){this.createNotificationError({message:l(s).detail||this.$tc("ld-opus.errors.action")})}finally{this.isSaving=!1}},deleteHint(s){return this.canAdmin?s.inUse?this.$tc("ld-opus.setup.processes.inUseHint"):"":this.$tc("ld-opus.setup.noPermission")},async remove(){const s=this.deleting;this.isSaving=!0;try{await i.deleteProcess(s.id),this.createNotificationSuccess({message:this.$tc("ld-opus.setup.processes.deleted",0,{name:s.label})}),this.$emit("changed")}catch(e){const{status:t,detail:o}=l(e);(t===409?this.createNotificationWarning:this.createNotificationError)({message:o||this.$tc("ld-opus.errors.action")})}finally{this.deleting=null,this.isSaving=!1,this.load()}},onSaved(){this.editing=null,this.$emit("changed"),this.load()}}};export{r as default};
