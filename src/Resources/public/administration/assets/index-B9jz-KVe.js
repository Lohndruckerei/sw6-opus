import{s,f as d}from"./setup-api-M3c_rpfb.js";import"./opus-api-C6EEhIiz.js";import{f as c}from"./format-CI0EC6MI.js";import{h as a}from"./ld-opus-Drbtqb-7.js";const{Mixin:u}=Shopware,o=t=>JSON.parse(JSON.stringify(t)),y={template:`
<section class="lu-rule-editor">
    <mt-button class="lu-workspace__back" variant="secondary" @click="back">
        <mt-icon name="regular-chevron-left-xs" size="12px" /> {{ $tc('ld-opus.setup.rules.back') }}
    </mt-button>

    <mt-loader v-if="isLoading" />

    <template v-else-if="form">
        <div class="lu-rule-editor__grid">
            <div class="lu-rule-editor__main">
                <mt-card :title="isNew ? $tc('ld-opus.setup.rules.create') : form.name" position-identifier="lu-rule-editor-base">
                    <div class="lu-form">
                        <mt-text-field v-model="form.name" :label="$tc('ld-opus.setup.rules.fieldName')" :help-text="$tc('ld-opus.setup.rules.helpName')"
                            :error="err('name')" :disabled="!canAdmin" required />
                        <mt-textarea v-model="form.description" :label="$tc('ld-opus.setup.rules.fieldDescription')"
                            :help-text="$tc('ld-opus.setup.rules.helpDescription')" :maxlength="1000" :disabled="!canAdmin" />
                        <mt-number-field v-model="form.priority" number-type="int" :label="$tc('ld-opus.setup.rules.fieldPriority')"
                            :help-text="$tc('ld-opus.setup.rules.helpPriority')" :error="err('priority')" :disabled="!canAdmin" />
                        <mt-switch v-model="form.active" :label="$tc('ld-opus.setup.rules.fieldActive')" :help-text="$tc('ld-opus.setup.rules.helpActive')" :disabled="!canAdmin" />
                    </div>
                    <p v-if="!isNew && rule.updatedAt" class="ldd-muted">{{ $tc('ld-opus.setup.rules.updatedAt', 0, { time: formatDateTime(rule.updatedAt, { short: true }) }) }}</p>
                </mt-card>

                <mt-card :title="$tc('ld-opus.setup.rules.conditionsTitle')" position-identifier="lu-rule-editor-conditions">
                    <p class="ldd-muted lu-rule-editor__intro">{{ $tc('ld-opus.setup.rules.conditionsIntro') }}</p>
                    <lu-condition-node
                        :node="form.conditions"
                        :types="types"
                        :vocabulary="vocabulary"
                        :errors="errors"
                        path="conditions"
                        :depth="0"
                        :disabled="!canAdmin"
                    />
                </mt-card>

                <mt-card :title="$tc('ld-opus.setup.rules.actionsTitle')" position-identifier="lu-rule-editor-actions">
                    <p class="ldd-muted lu-rule-editor__intro">{{ $tc('ld-opus.setup.rules.actionsIntro') }}</p>
                    <lu-action-row
                        v-for="(action, index) in form.actions"
                        :key="index"
                        :action="action"
                        :index="index"
                        :stations="stations"
                        :processes="processes"
                        :setting-types="settingTypes"
                        :vocabulary="vocabulary"
                        :errors="errors"
                        :path="'actions/' + index"
                        :disabled="!canAdmin"
                        @remove="form.actions.splice(index, 1)"
                    />
                    <p v-if="err('actions')" class="lu-form__error">{{ errors.actions }}</p>
                    <mt-button v-if="canAdmin" variant="secondary" size="small" @click="addAction">
                        <mt-icon name="regular-plus-circle" size="14px" /> {{ $tc('ld-opus.setup.act.add') }}
                    </mt-button>
                </mt-card>

                <div class="lu-setup__actions">
                    <mt-button
                        v-tooltip="{ message: $tc('ld-opus.setup.noPermission'), disabled: canAdmin }"
                        variant="primary"
                        :disabled="!canAdmin || isSaving || !changed"
                        @click="save"
                    >
                        {{ $tc(isNew ? 'ld-opus.setup.rules.createButton' : 'ld-opus.setup.save') }}
                    </mt-button>
                    <span v-if="changed" class="ldd-muted">{{ $tc('ld-opus.setup.rules.unsaved') }}</span>
                </div>

                <mt-card v-if="!isNew" :title="$tc('ld-opus.setup.history')" position-identifier="lu-rule-editor-history">
                    <lu-change-log :key="logKey" kind="rule" :item-id="rule.id" />
                </mt-card>
            </div>

            <aside class="lu-rule-editor__side">
                <lu-simulator :draft-rule="draft" compact />
            </aside>
        </div>
    </template>
</section>`,mixins:[u.getByName("notification")],props:{ruleId:{type:String,required:!0},canAdmin:{type:Boolean,default:!1}},data(){return{rule:null,form:null,original:null,stations:[],processes:[],settingTypes:[],types:[],vocabulary:{calculation:[],material:[],options:[],print:[]},errors:{},isLoading:!1,isSaving:!1,logKey:0}},computed:{isNew(){return this.ruleId==="neu"},payload(){const t=this.form;return{name:(t.name||"").trim(),description:(t.description||"").trim()||null,priority:Number.isInteger(t.priority)?t.priority:Number(t.priority)||0,active:t.active,conditions:t.conditions.conditions.length?o(t.conditions):null,actions:o(t.actions)}},draft(){return!this.form||!this.payload.actions.length?null:{id:this.isNew?null:this.rule.id,name:this.payload.name||this.$tc("ld-opus.setup.rules.draftName"),...this.payload}},changes(){return this.original?Object.fromEntries(Object.entries(this.payload).filter(([t,e])=>JSON.stringify(e)!==JSON.stringify(this.original[t]))):this.payload},changed(){return Object.keys(this.changes).length>0},defaultAction(){return this.processes.length?"addProcess":"addStation"}},watch:{ruleId(){this.load()}},created(){this.load()},methods:{formatDateTime:c,err(t){return this.errors[t]?{detail:this.errors[t]}:null},toForm(t){return{name:t.name||"",description:t.description||"",priority:t.priority??0,active:t.active??!0,conditions:t.conditions?o(t.conditions):{type:"all",conditions:[]},actions:o(t.actions||[])}},setRule(t){this.rule=t,this.form=this.toForm(t),this.original=t.id?o(this.payload):null},async load(){this.isLoading=!0,this.errors={};try{const[t,e,r,i,l]=await Promise.all([s.stations(),s.conditions(),this.isNew?Promise.resolve(null):s.rule(this.ruleId),s.processes().catch(()=>({processes:[]})),s.settingTypes().catch(()=>({settingTypes:[]}))]);this.stations=t.stations,this.processes=this.stations.some(n=>n.processId)?i.processes:[],this.settingTypes=this.processes.length?l.settingTypes:[],this.types=e.types,this.vocabulary=e.vocabulary,this.setRule(r||{name:"",description:"",priority:0,active:!0,conditions:null,actions:[{type:this.defaultAction}]})}catch(t){this.createNotificationError({message:a(t).detail||this.$tc("ld-opus.errors.load")}),this.form=null}finally{this.isLoading=!1}},addAction(){this.form.actions.push({type:this.defaultAction})},async save(){this.isSaving=!0,this.errors={};try{const t=this.isNew?await s.createRule(this.payload):await s.updateRule(this.rule.id,{...this.changes,expectedUpdatedAt:this.rule.updatedAt});if(this.createNotificationSuccess({message:this.$tc("ld-opus.setup.rules.saved",0,{name:t.name})}),this.isNew){this.$router.replace({name:"ld.opus.setupRule",params:{ruleId:t.id}});return}this.setRule(t),this.logKey+=1}catch(t){const{status:e,detail:r,meta:i}=a(t);e===422?(this.errors=d(t),this.createNotificationError({message:r||this.$tc("ld-opus.errors.action")})):e===409&&(i!=null&&i.rule)?(this.setRule(i.rule),this.createNotificationWarning({message:r||this.$tc("ld-opus.errors.conflict")})):this.createNotificationError({message:r||this.$tc("ld-opus.errors.action")})}finally{this.isSaving=!1}},back(){this.$router.push({name:"ld.opus.setup",params:{tab:"regeln"}})}}};export{y as default};
