<script setup lang="ts">
import { computed } from 'vue';
import ReportFilters from '@/components/reports/ReportFilters.vue';
import StatTile from '@/components/reports/StatTile.vue';
import EmptyState from '@/components/states/EmptyState.vue';
import { useTrans } from '@/composables/useTrans';
import AppLayout from '@/layouts/AppLayout.vue';
import type { LayoutData, ProposalsSummaryData, ReportFilterOptions, ReportFilterValues } from '@/types';

/**
 * "Report › Dashboard proposte" (R-01; M10 §5; D-522): proposals of the season of the top bar by
 * status, sold value (list, final, average discount), approval rate, groups waiting for the
 * client's choice and, with the filter, the cancelled ones. Every figure comes from the server.
 */
const props = defineProps<{
    layout: LayoutData;
    season: string | null;
    filters?: ReportFilterValues;
    filterErrors?: Partial<Record<keyof ReportFilterValues, string>>;
    options?: ReportFilterOptions;
    report?: { summary: ProposalsSummaryData } | null;
}>();

const { t } = useTrans();

const summary = computed(() => props.report?.summary ?? null);
const dash = computed(() => t('reports.proposals.none'));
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
                    {{ t('reports.proposals.intro') }}
                </p>

                <ReportFilters
                    :filters="filters"
                    :errors="filterErrors ?? {}"
                    :options="options"
                />

                <template v-if="summary">
                    <EmptyState
                        v-if="summary.total === 0"
                        :title="t('reports.proposals.empty_title')"
                        :message="t('reports.proposals.empty_message')"
                    />
                    <template v-else>
                        <section class="flex flex-col gap-3">
                            <h2 class="text-base font-semibold text-ink">
                                {{ t('reports.proposals.sold') }}
                            </h2>
                            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                <StatTile
                                    :label="t('reports.proposals.final')"
                                    :value="`€ ${summary.sold.final}`"
                                    :hint="summary.sold.count === 1 ? t('reports.proposals.sold_count_one') : t('reports.proposals.sold_count', { count: String(summary.sold.count) })"
                                    tone="success"
                                />
                                <StatTile
                                    :label="t('reports.proposals.list')"
                                    :value="`€ ${summary.sold.list}`"
                                />
                                <StatTile
                                    :label="t('reports.proposals.discount')"
                                    :value="summary.sold.discount !== null ? `${summary.sold.discount}%` : dash"
                                />
                                <StatTile
                                    :label="t('reports.proposals.approval_rate')"
                                    :value="summary.approvalRate !== null ? `${summary.approvalRate}%` : dash"
                                    :hint="t('reports.proposals.approval_rate_hint')"
                                />
                            </div>
                            <div
                                v-if="summary.awaitingChoice.count > 0 || summary.cancelled"
                                class="grid gap-3 sm:grid-cols-2"
                            >
                                <StatTile
                                    v-if="summary.awaitingChoice.count > 0"
                                    :label="t('reports.proposals.awaiting_choice')"
                                    :value="String(summary.awaitingChoice.count)"
                                    :hint="t(summary.awaitingChoice.count === 1 ? 'reports.proposals.awaiting_choice_hint_one' : 'reports.proposals.awaiting_choice_hint', { count: String(summary.awaitingChoice.count), max: summary.awaitingChoice.max })"
                                    tone="notice"
                                />
                                <StatTile
                                    v-if="summary.cancelled"
                                    :label="t('reports.proposals.cancelled')"
                                    :value="String(summary.cancelled.count)"
                                    :hint="t(summary.cancelled.count === 1 ? 'reports.proposals.cancelled_hint_one' : 'reports.proposals.cancelled_hint', { count: String(summary.cancelled.count), final: summary.cancelled.final })"
                                    tone="muted"
                                />
                            </div>
                        </section>

                        <section class="flex flex-col gap-3">
                            <h2 class="text-base font-semibold text-ink">
                                {{ t('reports.proposals.by_status') }}
                            </h2>
                            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                                <StatTile
                                    :label="t('reports.proposals.total')"
                                    :value="String(summary.total)"
                                />
                                <StatTile
                                    v-for="count in summary.counts"
                                    :key="count.status"
                                    :label="count.label"
                                    :value="String(count.count)"
                                    :tone="count.count === 0 ? 'muted' : 'default'"
                                />
                            </div>
                        </section>
                    </template>
                </template>
            </template>
        </div>
    </AppLayout>
</template>
