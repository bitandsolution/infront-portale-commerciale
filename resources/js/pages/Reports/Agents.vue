<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import ReportFilters from '@/components/reports/ReportFilters.vue';
import EmptyState from '@/components/states/EmptyState.vue';
import { useTrans } from '@/composables/useTrans';
import AppLayout from '@/layouts/AppLayout.vue';
import type { AgentReportRowData, LayoutData, ReportFilterOptions, ReportFilterValues } from '@/types';

/**
 * "Report › Proposte per agente" (R-02; M10 §5; D-522): for each agent the proposals of the season
 * of the top bar by status, the sold value and the approval rate by group; also the active agents
 * without proposals. The name opens R-01 filtered on the agent. Table from 1024 px, cards below.
 */
defineProps<{
    layout: LayoutData;
    season: string | null;
    filters?: ReportFilterValues;
    filterErrors?: Partial<Record<keyof ReportFilterValues, string>>;
    options?: ReportFilterOptions;
    report?: { agents: AgentReportRowData[] } | null;
}>();

const { t } = useTrans();
</script>

<template>
    <AppLayout :layout="layout">
        <div class="mx-auto flex max-w-6xl flex-col gap-5 p-4 md:p-6">
            <EmptyState
                v-if="!season || !filters || !options"
                :title="t('reports.no_season')"
            />
            <template v-else>
                <p class="max-w-3xl text-sm leading-relaxed text-muted">
                    {{ t('reports.agents.intro') }}
                </p>

                <ReportFilters
                    :filters="filters"
                    :errors="filterErrors ?? {}"
                    :options="options"
                    :hide="['agente']"
                />

                <div
                    v-if="report"
                    class="overflow-hidden rounded-[14px] border border-line bg-white"
                >
                    <EmptyState
                        v-if="report.agents.length === 0"
                        :title="t('reports.agents.empty_title')"
                        :message="t('reports.agents.empty_message')"
                    />
                    <template v-else>
                        <table class="hidden w-full text-left text-sm lg:table">
                            <thead class="border-b border-line bg-surface text-[13px] text-muted">
                                <tr>
                                    <th
                                        scope="col"
                                        class="px-4 py-3 font-medium"
                                    >
                                        {{ t('reports.agents.columns.agent') }}
                                    </th>
                                    <th
                                        v-for="column in ['total', 'drafts', 'submitted', 'approved', 'rejected']"
                                        :key="column"
                                        scope="col"
                                        class="px-3 py-3 text-right font-medium"
                                    >
                                        {{ t(`reports.agents.columns.${column}`) }}
                                    </th>
                                    <th
                                        v-if="filters.annullate === '1'"
                                        scope="col"
                                        class="px-3 py-3 text-right font-medium"
                                    >
                                        {{ t('reports.agents.columns.cancelled') }}
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-3 py-3 text-right font-medium"
                                    >
                                        {{ t('reports.agents.columns.sold') }}
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-4 py-3 text-right font-medium"
                                    >
                                        {{ t('reports.agents.columns.rate') }}
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-line">
                                <tr
                                    v-for="row in report.agents"
                                    :key="row.id"
                                    class="hover:bg-surface/60"
                                >
                                    <td class="px-4 py-3 font-medium">
                                        <Link
                                            :href="row.url"
                                            class="text-ink underline-offset-2 hover:text-accent hover:underline"
                                            :aria-label="t('reports.agents.open', { name: row.name })"
                                        >
                                            {{ row.name }}
                                        </Link>
                                        <span
                                            v-if="!row.active"
                                            class="ml-1 text-[13px] font-normal text-muted"
                                        >· {{ t('reports.inactive_agent') }}</span>
                                    </td>
                                    <td class="px-3 py-3 text-right font-mono">
                                        {{ row.total }}
                                    </td>
                                    <td class="px-3 py-3 text-right font-mono text-muted">
                                        {{ row.drafts }}
                                    </td>
                                    <td class="px-3 py-3 text-right font-mono">
                                        {{ row.submitted }}
                                    </td>
                                    <td class="px-3 py-3 text-right font-mono">
                                        {{ row.approved }}
                                    </td>
                                    <td class="px-3 py-3 text-right font-mono">
                                        {{ row.rejected }}
                                    </td>
                                    <td
                                        v-if="filters.annullate === '1'"
                                        class="px-3 py-3 text-right font-mono"
                                    >
                                        {{ row.cancelled }}
                                    </td>
                                    <td class="px-3 py-3 text-right font-mono whitespace-nowrap">
                                        {{ row.sold }}
                                    </td>
                                    <td class="px-4 py-3 text-right font-mono">
                                        {{ row.approvalRate !== null ? `${row.approvalRate}%` : '—' }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>

                        <ul class="divide-y divide-line lg:hidden">
                            <li
                                v-for="row in report.agents"
                                :key="row.id"
                                class="flex flex-col gap-1 p-4 text-sm"
                            >
                                <Link
                                    :href="row.url"
                                    class="font-medium text-ink"
                                >
                                    {{ row.name }}
                                    <span
                                        v-if="!row.active"
                                        class="font-normal text-muted"
                                    >· {{ t('reports.inactive_agent') }}</span>
                                </Link>
                                <span class="text-muted">
                                    {{ t('reports.agents.columns.total') }} {{ row.total }} ·
                                    {{ t('reports.agents.columns.submitted') }} {{ row.submitted }} ·
                                    {{ t('reports.agents.columns.approved') }} {{ row.approved }} ·
                                    {{ t('reports.agents.columns.rejected') }} {{ row.rejected }}
                                </span>
                                <span class="font-mono">€ {{ row.sold }} · {{ row.approvalRate !== null ? `${row.approvalRate}%` : '—' }}</span>
                            </li>
                        </ul>
                    </template>
                </div>
            </template>
        </div>
    </AppLayout>
</template>
