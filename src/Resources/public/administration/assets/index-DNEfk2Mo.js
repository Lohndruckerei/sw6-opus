const r={template:`
<dl class="lu-configuration">
    <template v-for="row in job.configuration || []" :key="row.key">
        <dt>{{ row.label }}</dt>
        <dd :class="{ 'is--changed': row.ordered !== null }">
            <mt-icon v-if="row.ordered !== null" name="regular-exclamation-triangle" size="12px" />
            <span>{{ row.value }}</span>
            <span v-if="row.ordered !== null" class="lu-ordered" :title="changedBy(row)">{{ $tc('ld-opus.configuration.ordered', 0, { value: row.ordered || '–' }) }}</span>
        </dd>
    </template>
</dl>`,props:{job:{type:Object,required:!0}},methods:{changedBy(e){return e.by?this.$tc("ld-opus.configuration.changedBy",0,{name:e.by}):null}}};export{r as default};
