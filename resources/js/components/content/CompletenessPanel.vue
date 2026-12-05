<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronDown, CircleCheck, ClipboardCheck } from '@lucide/vue';
import { ref } from 'vue';
import { useTrans } from '@/composables/useTrans';
import type { ContentCompleteness } from '@/types';

/**
 * Panel "Completezza" of the slide library (M08 F-09; D-489, D-504…D-508; F6-04): for every sellable
 * club of the season the missing or old KPI, the missing mandatory slides of the club document and the
 * tiers and formats of the price list without a slide; the last row is the network document (Infront
 * slides). Read only, closed by default; the warnings never block a document.
 */
defineProps<{
    completeness: ContentCompleteness;
}>();

const { t } = useTrans();

const open = ref(false);
</script>

<template>
    <section class="rounded-[14px] border border-line bg-white">
        <button
            type="button"
            class="flex min-h-11 w-full items-center justify-between gap-3 px-4 py-3 text-left focus-visible:outline-2 focus-visible:outline-accent"
            :aria-expanded="open"
            aria-controls="completeness-details"
            @click="open = !open"
        >
            <span class="flex flex-wrap items-center gap-x-3 gap-y-1">
                <span class="flex items-center gap-2 text-base font-semibold text-ink">
                    <ClipboardCheck
                        :size="18"
                        :stroke-width="2"
                        class="text-accent"
                        aria-hidden="true"
                    />
                    {{ t('content.completeness.title') }}
                </span>
                <span class="text-sm text-muted">
                    {{ t('content.completeness.summary', { complete: String(completeness.complete), total: String(completeness.total) }) }}
                </span>
            </span>
            <span class="flex items-center gap-1 text-sm text-accent">
                {{ open ? t('content.completeness.hide') : t('content.completeness.show') }}
                <ChevronDown
                    :size="18"
                    :stroke-width="2"
                    :class="open ? 'rotate-180' : ''"
                    aria-hidden="true"
                />
            </span>
        </button>

        <div
            v-if="open"
            id="completeness-details"
            class="flex flex-col gap-3 border-t border-line px-4 py-3"
        >
            <p class="max-w-3xl text-sm leading-relaxed text-muted">
                {{ t('content.completeness.intro') }}
            </p>
            <p
                v-if="!completeness.hasPriceList"
                role="note"
                class="rounded-[10px] bg-notice-soft px-3 py-2 text-sm text-notice"
            >
                {{ t('content.completeness.no_price_list') }}
            </p>
            <p
                v-if="completeness.total === 0"
                class="text-sm text-muted"
            >
                {{ t('content.completeness.no_clubs') }}
            </p>

            <ul class="divide-y divide-line">
                <li
                    v-for="row in completeness.rows"
                    :key="row.key"
                    class="flex flex-col gap-1 py-2.5 sm:flex-row sm:items-start sm:gap-4"
                >
                    <div class="flex items-center gap-2 sm:w-64 sm:shrink-0">
                        <span
                            class="text-sm font-semibold"
                            :class="row.isNetwork ? 'text-ink-soft' : 'text-ink'"
                        >
                            {{ row.name }}
                        </span>
                    </div>
                    <p
                        v-if="row.complete"
                        class="flex items-center gap-1.5 text-sm text-success"
                    >
                        <CircleCheck
                            :size="16"
                            :stroke-width="2"
                            aria-hidden="true"
                        />
                        {{ t('content.completeness.complete') }}
                    </p>
                    <ul
                        v-else
                        class="flex flex-col gap-0.5 text-sm text-ink"
                    >
                        <li v-if="row.missingKpis.length > 0">
                            {{ t('content.completeness.kpis_missing', { missing: String(row.missingKpis.length), total: String(row.kpiTotal) }) }}
                        </li>
                        <li v-if="row.staleKpis.length > 0">
                            {{ t('content.completeness.kpis_stale', { count: String(row.staleKpis.length) }) }}
                        </li>
                        <li v-if="row.missingSlides.length > 0">
                            {{ t('content.completeness.slides_missing', { slides: row.missingSlides.join(', ') }) }}
                        </li>
                        <li v-if="row.uncoveredTiers.length > 0">
                            {{ t('content.completeness.tiers_uncovered', { names: row.uncoveredTiers.join(', ') }) }}
                        </li>
                        <li v-if="row.uncoveredFormats.length > 0">
                            {{ t('content.completeness.formats_uncovered', { names: row.uncoveredFormats.join(', ') }) }}
                        </li>
                        <li v-if="row.kpiUrl && (row.missingKpis.length > 0 || row.staleKpis.length > 0)">
                            <Link
                                :href="row.kpiUrl"
                                class="text-accent underline-offset-2 hover:underline focus-visible:outline-2 focus-visible:outline-accent"
                            >
                                {{ t('content.completeness.open_kpis', { club: row.name }) }}
                            </Link>
                        </li>
                    </ul>
                </li>
            </ul>
        </div>
    </section>
</template>
