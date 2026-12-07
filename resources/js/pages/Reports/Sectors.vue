<script setup lang="ts">
import ReportFilters from '@/components/reports/ReportFilters.vue';
import EmptyState from '@/components/states/EmptyState.vue';
import { useTrans } from '@/composables/useTrans';
import AppLayout from '@/layouts/AppLayout.vue';
import type { LayoutData, ReportFilterOptions, ReportFilterValues, SectorReportRowData } from '@/types';

/**
 * "Report › Clienti per settore" (R-05; M10 §5; D-522): clients and proposals of the season of the
 * top bar by commodity sector, approved proposals and sold value with its share. Table from
 * 1024 px, cards below.
 */
defineProps<{
    layout: LayoutData;
    season: string | null;
    filters?: ReportFilterValues;
    filterErrors?: Partial<Record<keyof ReportFilterValues, string>>;
    options?: ReportFilterOptions;
    report?: { sectors: SectorReportRowData[] } | null;
}>();

const { t } = useTrans();

const columns = ['clients', 'proposals', 'approved'] as const;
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
                    {{ t('reports.sectors.intro') }}
                </p>

                <ReportFilters
                    :filters="filters"
                    :errors="filterErrors ?? {}"
                    :options="options"
                />

                <div
                    v-if="report"
                    class="overflow-hidden rounded-[14px] border border-line bg-white"
                >
                    <EmptyState
                        v-if="report.sectors.length === 0"
                        :title="t('reports.sectors.empty_title')"
                        :message="t('reports.sectors.empty_message')"
                    />
                    <template v-else>
                        <table class="hidden w-full text-left text-sm lg:table">
                            <thead class="border-b border-line bg-surface text-[13px] text-muted">
                                <tr>
                                    <th
                                        scope="col"
                                        class="px-4 py-3 font-medium"
                                    >
                                        {{ t('reports.sectors.columns.sector') }}
                                    </th>
                                    <th
                                        v-for="column in columns"
                                        :key="column"
                                        scope="col"
                                        class="px-3 py-3 text-right font-medium"
                                    >
                                        {{ t(`reports.sectors.columns.${column}`) }}
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-3 py-3 text-right font-medium"
                                    >
                                        {{ t('reports.sectors.columns.sold') }}
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-4 py-3 text-right font-medium"
                                    >
                                        {{ t('reports.sectors.columns.share') }}
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-line">
                                <tr
                                    v-for="row in report.sectors"
                                    :key="row.id ?? 0"
                                    class="hover:bg-surface/60"
                                >
                                    <td class="px-4 py-3 font-medium">
                                        {{ row.name }}
                                        <span
                                            v-if="!row.active"
                                            class="ml-1 text-[13px] font-normal text-muted"
                                        >· {{ t('reports.sectors.inactive') }}</span>
                                    </td>
                                    <td
                                        v-for="column in columns"
                                        :key="column"
                                        class="px-3 py-3 text-right font-mono"
                                    >
                                        {{ row[column] }}
                                    </td>
                                    <td class="px-3 py-3 text-right font-mono whitespace-nowrap">
                                        {{ row.soldFinal }}
                                    </td>
                                    <td class="px-4 py-3 text-right font-mono">
                                        {{ row.share !== null ? `${row.share}%` : '—' }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>

                        <ul class="divide-y divide-line lg:hidden">
                            <li
                                v-for="row in report.sectors"
                                :key="row.id ?? 0"
                                class="flex flex-col gap-1 p-4 text-sm"
                            >
                                <span class="font-medium text-ink">{{ row.name }}</span>
                                <span class="text-muted">
                                    {{ t('reports.sectors.columns.clients') }} {{ row.clients }} ·
                                    {{ t('reports.sectors.columns.proposals') }} {{ row.proposals }} ·
                                    {{ t('reports.sectors.columns.approved') }} {{ row.approved }}
                                </span>
                                <span class="font-mono">€ {{ row.soldFinal }} · {{ row.share !== null ? `${row.share}%` : '—' }}</span>
                            </li>
                        </ul>
                    </template>
                </div>
            </template>
        </div>
    </AppLayout>
</template>
