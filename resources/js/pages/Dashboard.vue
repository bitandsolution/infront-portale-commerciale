<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowRight, CheckCircle2, Lock, Plus, TriangleAlert } from '@lucide/vue';
import { computed } from 'vue';
import { buttonClasses } from '@/components/buttons';
import StatTile from '@/components/reports/StatTile.vue';
import EmptyState from '@/components/states/EmptyState.vue';
import StatusPill from '@/components/StatusPill.vue';
import SpecialRequestBadge from '@/components/proposals/SpecialRequestBadge.vue';
import { useTrans } from '@/composables/useTrans';
import AppLayout from '@/layouts/AppLayout.vue';
import type { LayoutData, ProposalDraftRow, ProposalPendingGroup, ProposalsSummaryData } from '@/types';

/**
 * "Dashboard" by role (D-161, D-526) on the season of the top bar. The agent sees R-06: the tiles
 * of the own proposals, the last ones changed and "Nuova proposta". Admin and manager see the
 * tiles of every proposal, the first groups "Da approvare" and the warnings with the page that
 * solves them. Every figure comes from the server.
 */
interface DashboardAlertData {
    kind: string;
    message: string;
    url: string;
}

interface AgentDashboard {
    summary: ProposalsSummaryData;
    recent: ProposalDraftRow[];
    mineUrl: string;
    newUrl: string;
}

interface BackOfficeDashboard {
    summary: ProposalsSummaryData;
    pending: ProposalPendingGroup[];
    pendingCount: number;
    pendingUrl: string;
    reportUrl: string;
    alerts: DashboardAlertData[];
}

const props = defineProps<{
    layout: LayoutData;
    season: string | null;
    personal: boolean;
    dashboard: AgentDashboard | BackOfficeDashboard | null;
}>();

const { t } = useTrans();

const agent = computed(() => (props.personal ? (props.dashboard as AgentDashboard | null) : null));
const backOffice = computed(() => (props.personal ? null : (props.dashboard as BackOfficeDashboard | null)));
const summary = computed(() => props.dashboard?.summary ?? null);
const dash = computed(() => t('reports.proposals.none'));
const pendingCount = computed(() => {
    const count = backOffice.value?.pendingCount ?? 0;

    return count === 1 ? t('dashboard.pending_count_one') : t('dashboard.pending_count', { count: String(count) });
});
</script>

<template>
    <AppLayout :layout="layout">
        <div class="mx-auto flex max-w-6xl flex-col gap-6 p-4 md:p-6">
            <EmptyState
                v-if="!season || !dashboard || !summary"
                :title="t('dashboard.no_season')"
            />
            <template v-else>
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <p class="max-w-3xl text-sm leading-relaxed text-muted">
                        {{ personal ? t('dashboard.agent_intro', { season }) : t('dashboard.back_office_intro', { season }) }}
                    </p>
                    <Link
                        v-if="agent"
                        :href="agent.newUrl"
                        :class="buttonClasses.primary"
                    >
                        <Plus
                            :size="16"
                            :stroke-width="2"
                            aria-hidden="true"
                        />
                        {{ t('dashboard.new_proposal') }}
                    </Link>
                    <Link
                        v-else-if="backOffice"
                        :href="backOffice.reportUrl"
                        :class="buttonClasses.secondary"
                    >
                        {{ t('dashboard.report') }}
                    </Link>
                </div>

                <section class="flex flex-col gap-3">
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
                    <StatTile
                        v-if="summary.awaitingChoice.count > 0"
                        :label="t('reports.proposals.awaiting_choice')"
                        :value="String(summary.awaitingChoice.count)"
                        :hint="t(summary.awaitingChoice.count === 1 ? 'reports.proposals.awaiting_choice_hint_one' : 'reports.proposals.awaiting_choice_hint', { count: String(summary.awaitingChoice.count), max: summary.awaitingChoice.max })"
                        tone="notice"
                    />
                </section>

                <!-- Agent (R-06): the last proposals changed. -->
                <section
                    v-if="agent"
                    class="flex flex-col gap-3"
                >
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-base font-semibold text-ink">
                            {{ t('dashboard.recent') }}
                        </h2>
                        <Link
                            :href="agent.mineUrl"
                            class="inline-flex items-center gap-1 text-sm font-medium text-accent hover:underline"
                        >
                            {{ t('dashboard.all_mine') }}
                            <ArrowRight
                                :size="14"
                                :stroke-width="2"
                                aria-hidden="true"
                            />
                        </Link>
                    </div>
                    <div class="overflow-hidden rounded-[14px] border border-line bg-white">
                        <EmptyState
                            v-if="agent.recent.length === 0"
                            :title="t('dashboard.recent_empty')"
                        />
                        <ul
                            v-else
                            class="divide-y divide-line"
                        >
                            <li
                                v-for="row in agent.recent"
                                :key="row.id"
                                class="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3 text-sm"
                            >
                                <span class="font-mono font-semibold">{{ row.number }}<template v-if="row.variant"> · {{ row.variant }}</template></span>
                                <span class="min-w-40 flex-1">
                                    <span class="block font-medium">{{ row.client }}</span>
                                    <span class="block text-[13px] text-muted">{{ row.updatedAt }}</span>
                                </span>
                                <span class="font-mono whitespace-nowrap">€ {{ row.listTotal }}</span>
                                <StatusPill
                                    :label="row.statusLabel"
                                    :tone="row.statusTone"
                                />
                                <Link
                                    :href="row.editUrl ?? row.groupUrl ?? ''"
                                    :class="buttonClasses.secondary"
                                >
                                    {{ t('dashboard.open') }}
                                </Link>
                            </li>
                        </ul>
                    </div>
                </section>

                <!-- Admin and manager: the queue and the warnings. -->
                <div
                    v-if="backOffice"
                    class="grid gap-6 lg:grid-cols-[3fr_2fr]"
                >
                    <section class="flex flex-col gap-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h2 class="text-base font-semibold text-ink">
                                    {{ t('dashboard.pending') }}
                                </h2>
                                <p
                                    v-if="backOffice.pendingCount > 0"
                                    class="text-[13px] text-muted"
                                >
                                    {{ pendingCount }}
                                </p>
                            </div>
                            <Link
                                v-if="backOffice.pendingCount > 0"
                                :href="backOffice.pendingUrl"
                                class="inline-flex items-center gap-1 text-sm font-medium text-accent hover:underline"
                            >
                                {{ t('dashboard.pending_all') }}
                                <ArrowRight
                                    :size="14"
                                    :stroke-width="2"
                                    aria-hidden="true"
                                />
                            </Link>
                        </div>
                        <div class="overflow-hidden rounded-[14px] border border-line bg-white">
                            <EmptyState
                                v-if="backOffice.pending.length === 0"
                                :title="t('dashboard.pending_empty')"
                            />
                            <ul
                                v-else
                                class="divide-y divide-line"
                            >
                                <li
                                    v-for="group in backOffice.pending"
                                    :key="group.id"
                                    class="flex flex-wrap items-start gap-x-4 gap-y-2 px-4 py-3 text-sm"
                                >
                                    <span class="font-mono font-semibold">{{ group.number }}</span>
                                    <span class="min-w-40 flex-1">
                                        <span class="block font-medium">{{ group.client }}</span>
                                        <SpecialRequestBadge
                                            v-if="group.specialRequest"
                                            class="mt-1"
                                        />
                                        <span class="block text-[13px] text-muted">{{ group.agent }}<template v-if="group.submittedAt"> · {{ t('dashboard.submitted_at', { date: group.submittedAt }) }}</template></span>
                                        <span
                                            v-if="group.problems.length > 0"
                                            class="mt-1 flex items-start gap-1.5 text-[13px] text-notice"
                                        >
                                            <TriangleAlert
                                                :size="14"
                                                :stroke-width="2"
                                                class="mt-0.5 shrink-0"
                                                aria-hidden="true"
                                            />
                                            {{ t('proposals.pending.problems', { clubs: group.problems.join('; ') }) }}
                                        </span>
                                        <span
                                            v-if="group.lockedBy"
                                            class="mt-1 flex items-center gap-1.5 text-[13px] text-muted"
                                        >
                                            <Lock
                                                :size="14"
                                                :stroke-width="2"
                                                aria-hidden="true"
                                            />
                                            {{ t('dashboard.locked_by', { name: group.lockedBy }) }}
                                        </span>
                                    </span>
                                    <span class="text-right font-mono whitespace-nowrap">
                                        <span
                                            v-for="total in group.totals"
                                            :key="total.letter ?? 'single'"
                                            class="block"
                                        >
                                            <span
                                                v-if="total.letter"
                                                class="text-muted"
                                            >{{ total.letter }} · </span>€ {{ total.total }}
                                        </span>
                                    </span>
                                    <Link
                                        :href="group.url"
                                        :class="buttonClasses.secondary"
                                        :aria-label="t('proposals.pending.open', { number: String(group.number) })"
                                    >
                                        {{ t('dashboard.open') }}
                                    </Link>
                                </li>
                            </ul>
                        </div>
                    </section>

                    <section class="flex flex-col gap-3">
                        <h2 class="text-base font-semibold text-ink">
                            {{ t('dashboard.alerts_title') }}
                        </h2>
                        <div class="overflow-hidden rounded-[14px] border border-line bg-white">
                            <p
                                v-if="backOffice.alerts.length === 0"
                                class="flex items-center gap-2 px-4 py-4 text-sm text-success"
                            >
                                <CheckCircle2
                                    :size="16"
                                    :stroke-width="2"
                                    aria-hidden="true"
                                />
                                {{ t('dashboard.alerts_empty') }}
                            </p>
                            <ul
                                v-else
                                class="divide-y divide-line"
                            >
                                <li
                                    v-for="alert in backOffice.alerts"
                                    :key="alert.kind"
                                    class="flex items-start gap-3 px-4 py-3 text-sm"
                                >
                                    <TriangleAlert
                                        :size="16"
                                        :stroke-width="2"
                                        class="mt-0.5 shrink-0 text-notice"
                                        aria-hidden="true"
                                    />
                                    <span class="flex-1">{{ alert.message }}</span>
                                    <Link
                                        :href="alert.url"
                                        class="shrink-0 font-medium text-accent hover:underline"
                                    >
                                        {{ t('dashboard.solve') }}
                                    </Link>
                                </li>
                            </ul>
                        </div>
                    </section>
                </div>
            </template>
        </div>
    </AppLayout>
</template>
