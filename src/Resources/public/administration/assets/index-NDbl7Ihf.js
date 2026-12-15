import{s as i}from"./setup-api-BYv_7Vo0.js";import"./opus-api-DN_ysecN.js";import{h as l}from"./ld-opus-E3nUVoQy.js";const{Mixin:a}=Shopware,u={template:`
<section class="lu-assignment-list">
    <ldd-info-card v-if="!fromOrdo && !isLoading" name="setup-assignments" :title="$tc('ld-opus.setup.assign.infoTitle')">
        {{ $tc('ld-opus.setup.assign.infoText') }}
    </ldd-info-card>

    <mt-banner v-if="fromOrdo" variant="info" icon="regular-info-circle" :title="$tc('ld-opus.setup.assign.ordoTitle')">
        {{ $tc('ld-opus.setup.assign.ordoText') }}
    </mt-banner>

    <div v-if="users.length" class="ldd-filters" role="group" :aria-label="$tc('ld-opus.setup.assign.filterLabel')">
        <button
            v-for="item in filterItems"
            :key="item.name"
            type="button"
            class="ldd-filter"
            :class="{ 'is--active': filter === item.name }"
            :aria-pressed="filter === item.name ? 'true' : 'false'"
            @click="filter = item.name"
        >{{ item.label }} <b>{{ item.count }}</b></button>
    </div>

    <table v-if="visibleUsers.length" class="lu-setup__table">
        <thead>
            <tr>
                <th>{{ $tc('ld-opus.setup.assign.columnUser') }}</th>
                <th>{{ $tc('ld-opus.setup.assign.columnStations') }}</th>
                <th>{{ $tc('ld-opus.setup.stations.columnStatus') }}</th>
                <th class="lu-setup__actions-col"><span class="lu-visually-hidden">{{ $tc('ld-opus.setup.columnActions') }}</span></th>
            </tr>
        </thead>
        <tbody>
            <tr v-for="user in visibleUsers" :key="user.userId" :class="{ 'is--inactive': !user.active }">
                <td>
                    <div class="ldd-namecell">
                        <span class="ldd-sicon" :class="{ 'is--off': !user.active }"><mt-icon name="regular-user" size="18px" /></span>
                        <div>
                            <span v-if="fromOrdo">{{ user.name }}</span>
                            <a v-else href="#" @click.prevent="editing = user">{{ user.name }}</a>
                            <small>{{ user.username }}</small>
                        </div>
                    </div>
                </td>
                <td>
                    <ldd-chip
                        v-for="station in stationsOf(user)"
                        :key="station.id"
                        color="c1"
                        :icon="station.icon || 'regular-cog'"
                        :label="station.active === false ? $tc('ld-opus.setup.assign.inactiveStation', 0, { name: station.name }) : station.name"
                    />
                    <span v-if="!user.stationIds.length" class="ldd-muted">{{ $tc('ld-opus.setup.assign.none') }}</span>
                </td>
                <td>
                    <ldd-status v-if="!user.active" state="off" :label="$tc('ld-opus.setup.inactive')" />
                    <ldd-status v-else-if="user.seesAll" state="ok" :label="$tc('ld-opus.setup.assign.seesAll')" />
                    <ldd-status v-else-if="!user.stationIds.length" state="warn" :label="$tc('ld-opus.setup.assign.noStation')" />
                    <ldd-status v-else state="ok" :label="$tc('ld-opus.setup.assign.assigned')" />
                </td>
                <td class="lu-setup__actions-col">
                    <sw-context-button>
                        <sw-context-menu-item v-if="!fromOrdo" @click="editing = user">{{ $tc('ld-opus.setup.assign.edit') }}</sw-context-menu-item>
                        <sw-context-menu-item @click="logFor = user">{{ $tc('ld-opus.setup.history') }}</sw-context-menu-item>
                    </sw-context-button>
                </td>
            </tr>
        </tbody>
    </table>

    <p v-else-if="users.length" class="ldd-muted">{{ $tc('ld-opus.setup.assign.filterEmpty') }}</p>

    <mt-empty-state
        v-else-if="!isLoading"
        :headline="$tc('ld-opus.setup.assign.emptyTitle')"
        :description="$tc('ld-opus.setup.assign.emptyText')"
        icon="regular-user"
    />

    <div v-if="editing">
        <lu-assignment-modal
            :user="editing"
            :stations="stations"
            @close="editing = null"
            @saved="onSaved"
            @reload="load"
        />
    </div>

    <div v-if="logFor">
        <sw-modal class="lu-modal" :class="lddDesignClass" :title="$tc('ld-opus.setup.historyTitle', 0, { name: logFor.name })" @modal-close="logFor = null">
            <lu-change-log kind="user" :item-id="logFor.userId" />
            <template #modal-footer>
                <mt-button variant="secondary" size="small" @click="logFor = null">{{ $tc('ld-opus.setup.close') }}</mt-button>
            </template>
        </sw-modal>
    </div>
</section>`,mixins:[a.getByName("notification"),Shopware.Mixin.getByName("ldd-design")],data(){return{users:[],stations:[],source:"opus",isLoading:!1,filter:"all",editing:null,logFor:null}},computed:{fromOrdo(){return this.source==="ordo"},filters(){return{all:()=>!0,none:s=>s.active&&!s.seesAll&&!s.stationIds.length,seesAll:s=>s.active&&s.seesAll,inactive:s=>!s.active}},filterItems(){return[{name:"all",label:this.$tc("ld-opus.setup.assign.filterAll")},{name:"none",label:this.$tc("ld-opus.setup.assign.noStation")},{name:"seesAll",label:this.$tc("ld-opus.setup.assign.seesAll")},{name:"inactive",label:this.$tc("ld-opus.setup.inactive")}].map(s=>({...s,count:this.users.filter(this.filters[s.name]).length})).filter(s=>s.name==="all"||s.count>0)},visibleUsers(){return this.users.filter(this.filters[this.filter]||this.filters.all)}},created(){this.load()},methods:{async load(){this.isLoading=!0;try{const[{users:s,source:t},{stations:e}]=await Promise.all([i.assignments(),i.stations()]);this.users=s,this.source=t||"opus",this.stations=e}catch(s){this.createNotificationError({message:l(s).detail||this.$tc("ld-opus.errors.load")})}finally{this.isLoading=!1}},stationsOf(s){return this.stations.filter(t=>s.stationIds.includes(t.id))},onSaved(s){const t=this.users.findIndex(e=>e.userId===s.userId);t>=0&&this.users.splice(t,1,s),this.editing=null}}};export{u as default};
