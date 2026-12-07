<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import ReportFilters from '@/components/reports/ReportFilters.vue';
import EmptyState from '@/components/states/EmptyState.vue';
import { useTrans } from '@/composables/useTrans';
import AppLayout from '@/layouts/AppLayout.vue';
import type { ClubReportData, LayoutData, ReportFilterOptions, ReportFilterValues } from '@/types';

/**
 * "Report › Proposte per club" (R-03; M10 §5; D-522): what the sold proposals of the season of the
 * top bar hold for each club, from their current frozen versions: value at list price, LED seconds
 * per match, partnership contracts by tier and hospitality seats by variant, with a total row. The
 * name opens R-01 filtered on the club. Table from 1024 px (scrolls sideways), cards below.
 */
defineProps<{
    layout: LayoutData;
    season: string | null;
    filters?: ReportFilterValues;
    filterErrors?: Partial<Record<keyof ReportFilterValues, string>>;
    options?: ReportFilterOptions;
    report?: { clubs: ClubReportData } | null;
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
                    {{ t('reports.clubs.intro') }}
                </p>

                <ReportFilters
                    :filters="filters"
                    :errors="filterErrors ?? {}"
                    :options="options"
                    :hide="['stato', 'annullate']"
                />

                <div
                    v-if="report"
                    class="overflow-hidden rounded-[14px] border border-line bg-white"
                >
                    <EmptyState
                        v-if="report.clubs.rows.length === 0"
                        :title="t('reports.clubs.empty_title')"
                        :message="t('reports.clubs.empty_message')"
                    />
                    <template v-else>
                        <div class="hidden overflow-x-auto lg:block">
                            <table class="w-full text-left text-sm">
                                <thead class="border-b border-line bg-surface text-[13px] text-muted">
                                    <tr>
                                        <th
                                            scope="col"
                                            rowspan="2"
                                            class="px-4 py-3 align-bottom font-medium"
                                        >
                                            {{ t('reports.clubs.columns.club') }}
                                        </th>
                                        <th
                                            scope="col"
                                            rowspan="2"
                                            class="px-3 py-3 text-right align-bottom font-medium"
                                        >
                                            {{ t('reports.clubs.columns.proposals') }}
                                        </th>
                                        <th
                                            scope="col"
                                            rowspan="2"
                                            class="px-3 py-3 text-right align-bottom font-medium"
                                        >
                                            {{ t('reports.clubs.columns.value') }}
                                        </th>
                                        <th
                                            scope="col"
                                            rowspan="2"
                                            class="px-3 py-3 text-right align-bottom font-medium"
                                        >
                                            {{ t('reports.clubs.columns.led') }}
                                        </th>
                                        <th
                                            v-if="report.clubs.tiers.length > 0"
                                            scope="colgroup"
                                            :colspan="report.clubs.tiers.length"
                                            class="border-l border-line px-3 pt-3 pb-1 text-center font-medium"
                                        >
                                            {{ t('reports.clubs.partnerships') }}
                                        </th>
                                        <th
                                            v-if="report.clubs.variants.length > 0"
                                            scope="colgroup"
                                            :colspan="report.clubs.variants.length"
                                            class="border-l border-line px-3 pt-3 pb-1 text-center font-medium"
                                        >
                                            {{ t('reports.clubs.hospitality') }}
                                        </th>
                                    </tr>
                                    <tr>
                                        <th
                                            v-for="(tier, index) in report.clubs.tiers"
                                            :key="`t${tier.id}`"
                                            scope="col"
                                            class="px-3 pb-3 text-right font-medium"
                                            :class="{ 'border-l border-line': index === 0 }"
                                        >
                                            {{ tier.name }}
                                        </th>
                                        <th
                                            v-for="(variant, index) in report.clubs.variants"
                                            :key="`v${variant.id}`"
                                            scope="col"
                                            class="px-3 pb-3 text-right font-medium"
                                            :class="{ 'border-l border-line': index === 0 }"
                                        >
                                            {{ variant.name }}
                                        </th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-line">
                                    <tr
                                        v-for="row in report.clubs.rows"
                                        :key="row.id"
                                        class="hover:bg-surface/60"
                                    >
                                        <td class="px-4 py-3 font-medium">
                                            <Link
                                                :href="row.url"
                                                class="text-ink underline-offset-2 hover:text-accent hover:underline"
                                                :aria-label="t('reports.clubs.open', { name: row.name })"
                                            >
                                                {{ row.name }}
                                            </Link>
                                        </td>
                                        <td class="px-3 py-3 text-right font-mono">
                                            {{ row.proposals }}
                                        </td>
                                        <td class="px-3 py-3 text-right font-mono whitespace-nowrap">
                                            {{ row.value }}
                                        </td>
                                        <td class="px-3 py-3 text-right font-mono whitespace-nowrap">
                                            {{ row.led ?? '—' }}
                                        </td>
                                        <td
                                            v-for="(count, index) in row.tiers"
                                            :key="`t${index}`"
                                            class="px-3 py-3 text-right font-mono"
                                            :class="{ 'border-l border-line': index === 0, 'text-muted': count === 0 }"
                                        >
                                            {{ count }}
                                        </td>
                                        <td
                                            v-for="(count, index) in row.seats"
                                            :key="`v${index}`"
                                            class="px-3 py-3 text-right font-mono"
                                            :class="{ 'border-l border-line': index === 0, 'text-muted': count === 0 }"
                                        >
                                            {{ count }}
                                        </td>
                                    </tr>
                                </tbody>
                                <tfoot
                                    v-if="report.clubs.total"
                                    class="border-t-2 border-line bg-surface font-medium"
                                >
                                    <tr>
                                        <th
                                            scope="row"
                                            class="px-4 py-3"
                                        >
                                            {{ t('reports.clubs.total') }}
                                        </th>
                                        <td />
                                        <td class="px-3 py-3 text-right font-mono whitespace-nowrap">
                                            {{ report.clubs.total.value }}
                                        </td>
                                        <td class="px-3 py-3 text-right font-mono whitespace-nowrap">
                                            {{ report.clubs.total.led ?? '—' }}
                                        </td>
                                        <td
                                            v-for="(count, index) in report.clubs.total.tiers"
                                            :key="`t${index}`"
                                            class="px-3 py-3 text-right font-mono"
                                            :class="{ 'border-l border-line': index === 0 }"
                                        >
                                            {{ count }}
                                        </td>
                                        <td
                                            v-for="(count, index) in report.clubs.total.seats"
                                            :key="`v${index}`"
                                            class="px-3 py-3 text-right font-mono"
                                            :class="{ 'border-l border-line': index === 0 }"
                                        >
                                            {{ count }}
                                        </td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>

                        <ul class="divide-y divide-line lg:hidden">
                            <li
                                v-for="row in report.clubs.rows"
                                :key="row.id"
                                class="flex flex-col gap-1 p-4 text-sm"
                            >
                                <Link
                                    :href="row.url"
                                    class="font-medium text-ink"
                                >
                                    {{ row.name }}
                                </Link>
                                <span class="font-mono">
                                    € {{ row.value }} · {{ t('reports.clubs.columns.proposals') }} {{ row.proposals }} · LED {{ row.led ?? '—' }}
                                </span>
                                <span class="text-muted">
                                    <template
                                        v-for="(tier, index) in report.clubs.tiers"
                                        :key="`t${tier.id}`"
                                    >{{ tier.name }} {{ row.tiers[index] }} · </template>
                                    <template
                                        v-for="(variant, index) in report.clubs.variants"
                                        :key="`v${variant.id}`"
                                    >{{ t('reports.clubs.columns.seats', { name: variant.name }) }} {{ row.seats[index] }}{{ index < report.clubs.variants.length - 1 ? ' · ' : '' }}</template>
                                </span>
                            </li>
                        </ul>
                    </template>
                </div>
            </template>
        </div>
    </AppLayout>
</template>
