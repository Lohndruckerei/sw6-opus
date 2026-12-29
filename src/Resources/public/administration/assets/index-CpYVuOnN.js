import{s}from"./setup-api-C2oEXVp3.js";import"./opus-api-Cfru061g.js";import{l}from"./ld-opus-IpYba-sc.js";const{Mixin:u}=Shopware,c={template:`
<section class="lu-rule-list">
    <ldd-info-card name="setup-rules" :title="$tc('ld-opus.setup.rules.infoTitle')">
        {{ $tc('ld-opus.setup.rules.infoText') }}
    </ldd-info-card>

    <div class="lu-setup__actions">
        <mt-button
            v-tooltip="{ message: $tc('ld-opus.setup.noPermission'), disabled: canAdmin }"
            variant="primary"
            :disabled="!canAdmin"
            @click="open('neu')"
        >
            <mt-icon name="regular-plus-circle" size="16px" />
            {{ $tc('ld-opus.setup.rules.create') }}
        </mt-button>
    </div>

    <div v-if="rules.length" class="lu-setup__scroll">
        <table class="lu-setup__table">
            <thead>
                <tr>
                    <th class="lu-num-inline">{{ $tc('ld-opus.setup.rules.columnPriority') }}</th>
                    <th>{{ $tc('ld-opus.setup.rules.columnName') }}</th>
                    <th>{{ $tc('ld-opus.setup.rules.columnConditions') }}</th>
                    <th>{{ $tc('ld-opus.setup.rules.columnActions') }}</th>
                    <th>{{ $tc('ld-opus.setup.stations.columnStatus') }}</th>
                    <th class="lu-setup__actions-col"><span class="lu-visually-hidden">{{ $tc('ld-opus.setup.columnActions') }}</span></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="rule in rules" :key="rule.id" :class="{ 'is--inactive': !rule.active }">
                    <td class="lu-num-inline">{{ rule.priority }}</td>
                    <td>
                        <a href="#" class="lu-setup__strong" @click.prevent="open(rule.id)">{{ rule.name }}</a>
                        <div v-if="rule.description" class="ldd-muted">{{ rule.description }}</div>
                    </td>
                    <td>{{ rule.summary.conditions }}</td>
                    <td>{{ rule.summary.actions }}</td>
                    <td><ldd-status :state="rule.active ? 'ok' : 'off'" :label="$tc(rule.active ? 'ld-opus.setup.active' : 'ld-opus.setup.inactive')" /></td>
                    <td class="lu-setup__actions-col">
                        <sw-context-button>
                            <sw-context-menu-item @click="open(rule.id)">{{ $tc(canAdmin ? 'ld-opus.setup.edit' : 'ld-opus.setup.view') }}</sw-context-menu-item>
                            <sw-context-menu-item :disabled="!canAdmin" @click="toggle(rule)">
                                {{ $tc(rule.active ? 'ld-opus.setup.rules.deactivate' : 'ld-opus.setup.rules.activate') }}
                            </sw-context-menu-item>
                            <sw-context-menu-item
                                v-tooltip="{ message: $tc('ld-opus.setup.noPermission'), disabled: canAdmin }"
                                variant="danger"
                                :disabled="!canAdmin"
                                @click="deleting = rule"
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
        :headline="$tc('ld-opus.setup.rules.emptyTitle')"
        :description="$tc('ld-opus.setup.rules.emptyText')"
        icon="regular-sliders-v"
        :button-text="canAdmin ? $tc('ld-opus.setup.rules.create') : null"
        @button-click="open('neu')"
    />

    <div v-if="deleting">
        <sw-modal class="lu-modal" :class="lddDesignClass" :title="$tc('ld-opus.setup.rules.deleteTitle', 0, { name: deleting.name })" variant="small" @modal-close="deleting = null">
            <p>{{ $tc('ld-opus.setup.rules.deleteText') }}</p>
            <template #modal-footer>
                <mt-button variant="secondary" size="small" @click="deleting = null">{{ $tc('global.default.cancel') }}</mt-button>
                <mt-button variant="critical" size="small" :disabled="isSaving" @click="remove">{{ $tc('ld-opus.setup.rules.deleteButton') }}</mt-button>
            </template>
        </sw-modal>
    </div>
</section>`,mixins:[u.getByName("notification"),Shopware.Mixin.getByName("ldd-design")],props:{canAdmin:{type:Boolean,default:!1}},data(){return{rules:[],isLoading:!1,isSaving:!1,deleting:null}},created(){this.load()},methods:{async load(){this.isLoading=!0;try{this.rules=(await s.rules()).rules}catch(t){this.createNotificationError({message:l(t).detail||this.$tc("ld-opus.errors.load")})}finally{this.isLoading=!1}},open(t){this.$router.push({name:"ld.opus.setupRule",params:{ruleId:t}})},async toggle(t){try{await s.updateRule(t.id,{active:!t.active,expectedUpdatedAt:t.updatedAt}),this.createNotificationSuccess({message:this.$tc(t.active?"ld-opus.setup.rules.deactivated":"ld-opus.setup.rules.activated",0,{name:t.name})})}catch(e){const{status:i,detail:a}=l(e);(i===409?this.createNotificationWarning:this.createNotificationError)({message:a||this.$tc("ld-opus.errors.action")})}this.load()},async remove(){const t=this.deleting;this.isSaving=!0;try{await s.deleteRule(t.id),this.createNotificationSuccess({message:this.$tc("ld-opus.setup.rules.deleted",0,{name:t.name})})}catch(e){this.createNotificationError({message:l(e).detail||this.$tc("ld-opus.errors.action")})}finally{this.isSaving=!1,this.deleting=null,this.load()}}}};export{c as default};
