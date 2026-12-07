<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import EmptyState from '@/components/states/EmptyState.vue';
import { useTrans } from '@/composables/useTrans';
import AppLayout from '@/layouts/AppLayout.vue';
import type { LayoutData } from '@/types';

/**
 * "Report › Occupazione magazzino" (R-04; M10 §5; D-523): every Infront club enrolled in the season
 * of the top bar, one table per kind of resource (LED pools, partnerships, hospitality) with the
 * residual of each value and, below it, committed of capacity; residuals below zero in red
 * ("oltre la capacità" when forced commitments caused them), resources not managed marked as such.
 * Each club lists its forced proposals with a link to the group. Everything comes formatted from
 * the server; the tables scroll sideways when the catalogue has many values.
 */
type Resource = 'pool' | 'partnership' | 'hospitality';

interface Cell {
    state: 'managed' | 'not_managed' | 'not_configured';
    remaining: string | null;
    committed: string | null;
    capacity: string | null;
    negative: boolean;
    overCapacity: boolean;
}

interface Report {
    groups: Array<{
        resource: Resource;
        columns: Array<{ id: number; name: string }>;
        totals: Array<{ remaining: string; committed: string; capacity: string; negative: boolean } | null>;
    }>;
    rows: Array<{
        id: number;
        name: string;
        cells: Record<Resource, Cell[]>;
        forced: Array<{ number: number; url: string }>;
    }>;
}

defineProps<{
    layout: LayoutData;
    season: string | null;
    report: Report | null;
    error: string | null;
    availabilityUrl: string | null;
}>();

const { t } = useTrans();
</script>

<template>
    <AppLayout :layout="layout">
        <div class="mx-auto flex max-w-6xl flex-col gap-5 p-4 md:p-6">
            <EmptyState
                v-if="!season"
                :title="t('inventory_report.no_season')"
            />
            <p
                v-else-if="error"
                role="alert"
                class="rounded-[14px] border border-notice-line bg-notice-soft p-4 text-sm text-notice"
            >
                {{ error }}
            </p>
            <template v-else-if="report">
                <div class="flex max-w-3xl flex-col gap-1 text-sm leading-relaxed text-muted">
                    <p>{{ t('inventory_report.intro') }}</p>
                    <Link
                        v-if="availabilityUrl"
                        :href="availabilityUrl"
                        class="self-start text-ink underline underline-offset-2 hover:text-accent"
                    >
                        {{ t('inventory_report.availability_link') }}
                    </Link>
                </div>

                <div
                    v-if="report.rows.length === 0"
                    class="overflow-hidden rounded-[14px] border border-line bg-white"
                >
                    <EmptyState
                        :title="t('inventory_report.empty_title')"
                        :message="t('inventory_report.empty_message')"
                    />
                </div>

                <template v-else>
                    <section
                        v-for="group in report.groups"
                        :key="group.resource"
                        class="flex flex-col gap-2"
                        :aria-labelledby="`r04-${group.resource}`"
                    >
                        <h2
                            :id="`r04-${group.resource}`"
                            class="text-base font-semibold text-ink"
                        >
                            {{ t(`inventory_report.resources.${group.resource}`) }}
                        </h2>
                        <div class="overflow-x-auto rounded-[14px] border border-line bg-white">
                            <p
                                v-if="group.columns.length === 0"
                                class="p-4 text-sm text-muted"
                            >
                                {{ t('inventory_report.no_columns') }}
                            </p>
                            <table
                                v-else
                                class="w-full text-left text-sm"
                            >
                                <thead class="border-b border-line bg-surface text-[13px] text-muted">
                                    <tr>
                                        <th
                                            scope="col"
                                            class="sticky left-0 bg-surface px-4 py-3 font-medium"
                                        >
                                            {{ t('inventory_report.club') }}
                                        </th>
                                        <th
                                            v-for="column in group.columns"
                                            :key="column.id"
                                            scope="col"
                                            class="px-3 py-3 text-right font-medium whitespace-nowrap"
                                        >
                                            {{ column.name }}
                                        </th>
                                        <th
                                            scope="col"
                                            class="px-4 py-3 font-medium"
                                        >
                                            {{ t('inventory_report.forced') }}
                                        </th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-line">
                                    <tr
                                        v-for="row in report.rows"
                                        :key="row.id"
                                    >
                                        <th
                                            scope="row"
                                            class="sticky left-0 bg-white px-4 py-3 font-medium text-ink"
                                        >
                                            {{ row.name }}
                                        </th>
                                        <td
                                            v-for="(cell, index) in row.cells[group.resource]"
                                            :key="index"
                                            class="px-3 py-2 text-right align-top whitespace-nowrap"
                                        >
                                            <template v-if="cell.state === 'managed'">
                                                <span
                                                    class="block font-mono"
                                                    :class="cell.negative ? 'font-semibold text-accent' : 'text-ink'"
                                                >{{ cell.remaining }}</span>
                                                <span class="block text-[12px] text-muted">{{ t('inventory_report.of', { committed: cell.committed ?? '', capacity: cell.capacity ?? '' }) }}</span>
                                                <span
                                                    v-if="cell.negative"
                                                    class="block text-[12px] text-accent"
                                                >{{ t(cell.overCapacity ? 'inventory_report.over_capacity' : 'inventory_report.negative') }}</span>
                                            </template>
                                            <template v-else>
                                                <span class="block text-[13px] text-muted">{{ t(cell.state === 'not_managed' ? 'inventory_report.not_managed' : 'inventory_report.not_configured') }}</span>
                                                <span
                                                    v-if="cell.committed"
                                                    class="block text-[12px] text-muted"
                                                >{{ t('inventory_report.committed_only', { committed: cell.committed }) }}</span>
                                            </template>
                                        </td>
                                        <td class="px-4 py-2 align-top">
                                            <span
                                                v-if="row.forced.length === 0"
                                                class="text-muted"
                                            >{{ t('inventory_report.no_forced') }}</span>
                                            <span
                                                v-else
                                                class="flex flex-wrap gap-x-2"
                                            >
                                                <Link
                                                    v-for="proposal in row.forced"
                                                    :key="proposal.number"
                                                    :href="proposal.url"
                                                    class="whitespace-nowrap text-accent underline underline-offset-2"
                                                    :aria-label="t('inventory_report.forced_label', { number: String(proposal.number) })"
                                                >{{ t('inventory_report.forced_proposal', { number: String(proposal.number) }) }}</Link>
                                            </span>
                                        </td>
                                    </tr>
                                </tbody>
                                <tfoot class="border-t-2 border-line bg-surface">
                                    <tr>
                                        <th
                                            scope="row"
                                            class="sticky left-0 bg-surface px-4 py-3 font-medium"
                                        >
                                            {{ t('inventory_report.total') }}
                                        </th>
                                        <td
                                            v-for="(total, index) in group.totals"
                                            :key="index"
                                            class="px-3 py-2 text-right align-top whitespace-nowrap"
                                        >
                                            <template v-if="total">
                                                <span
                                                    class="block font-mono font-medium"
                                                    :class="total.negative ? 'text-accent' : 'text-ink'"
                                                >{{ total.remaining }}</span>
                                                <span class="block text-[12px] text-muted">{{ t('inventory_report.of', { committed: total.committed, capacity: total.capacity }) }}</span>
                                            </template>
                                            <span
                                                v-else
                                                class="text-muted"
                                            >—</span>
                                        </td>
                                        <td />
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </section>
                </template>
            </template>
        </div>
    </AppLayout>
</template>
