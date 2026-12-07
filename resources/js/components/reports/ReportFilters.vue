<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import { buttonClasses } from '@/components/buttons';
import CheckboxField from '@/components/forms/CheckboxField.vue';
import SelectField from '@/components/forms/SelectField.vue';
import TextField from '@/components/forms/TextField.vue';
import { useTrans } from '@/composables/useTrans';
import type { ReportFilterOptions, ReportFilterValues } from '@/types';

/**
 * Common filters of the reports (M10 §5, D-522): period on the creation or the approval date,
 * club, agent, status, cancelled proposals. They live in the address (dal, al, data, club, agente,
 * stato, annullate); "Applica" reloads the page with them. Fields can be hidden by the page.
 */
const props = withDefaults(
    defineProps<{
        filters: ReportFilterValues;
        errors: Partial<Record<keyof ReportFilterValues, string>>;
        options: ReportFilterOptions;
        hide?: Array<keyof ReportFilterValues>;
    }>(),
    { hide: () => [] },
);

const { t } = useTrans();

const form = reactive({
    dal: props.filters.dal,
    al: props.filters.al,
    data: props.filters.data,
    club: props.filters.club,
    agente: props.filters.agente,
    stato: props.filters.stato,
    annullate: props.filters.annullate === '1',
});

const filtered = Object.entries(props.filters).some(([key, value]) => key !== 'data' && value !== '');

function shows(name: keyof ReportFilterValues): boolean {
    return !props.hide.includes(name);
}

function apply(): void {
    const query: Record<string, string> = {};

    for (const [key, value] of Object.entries(form)) {
        if (key === 'annullate') {
            if (value === true) {
                query.annullate = '1';
            }
        } else if (typeof value === 'string' && value !== '' && shows(key as keyof ReportFilterValues)) {
            query[key] = value;
        }
    }

    router.get(window.location.pathname, query, { preserveScroll: true });
}

function reset(): void {
    router.get(window.location.pathname, {}, { preserveScroll: true });
}
</script>

<template>
    <form
        class="flex flex-col gap-4 rounded-[14px] border border-line bg-white p-5"
        @submit.prevent="apply"
    >
        <h2 class="text-base font-semibold text-ink">
            {{ t('reports.filters.title') }}
        </h2>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <TextField
                v-model="form.dal"
                type="date"
                :label="t('reports.filters.from')"
                :error="errors.dal"
            />
            <TextField
                v-model="form.al"
                type="date"
                :label="t('reports.filters.to')"
                :error="errors.al"
            />
            <SelectField
                v-model="form.data"
                :label="t('reports.filters.basis')"
                :options="options.bases"
            />
            <SelectField
                v-if="shows('club')"
                v-model="form.club"
                :label="t('reports.filters.club')"
                :options="options.clubs"
                :placeholder="t('reports.filters.all_clubs')"
            />
            <SelectField
                v-if="shows('agente')"
                v-model="form.agente"
                :label="t('reports.filters.agent')"
                :options="options.agents"
                :placeholder="t('reports.filters.all_agents')"
            />
            <SelectField
                v-if="shows('stato')"
                v-model="form.stato"
                :label="t('reports.filters.status')"
                :options="options.statuses"
                :placeholder="t('reports.filters.all_statuses')"
            />
        </div>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <CheckboxField
                v-if="shows('annullate')"
                v-model="form.annullate"
                :label="t('reports.filters.cancelled')"
            />
            <span v-else />
            <div class="flex flex-wrap gap-2">
                <button
                    type="submit"
                    :class="buttonClasses.primary"
                >
                    {{ t('reports.filters.apply') }}
                </button>
                <button
                    v-if="filtered"
                    type="button"
                    :class="buttonClasses.secondary"
                    @click="reset"
                >
                    {{ t('reports.filters.reset') }}
                </button>
            </div>
        </div>
    </form>
</template>
