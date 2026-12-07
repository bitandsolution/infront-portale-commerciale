<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import { buttonClasses } from '@/components/buttons';
import TextField from '@/components/forms/TextField.vue';
import { useTrans } from '@/composables/useTrans';
import AppLayout from '@/layouts/AppLayout.vue';
import type { LayoutData } from '@/types';

/**
 * "Report › Accessi" (R-07; M10 §5, FL-02; D-525), admin only: successful logins by user and failed
 * accesses by attempted e-mail in the period, active users without a login since a number of days.
 * The filters live in the address (dal, al, giorni); everything comes formatted from the server.
 * Tables from 1024 px, cards below.
 */
interface Filters {
    dal: string;
    al: string;
    giorni: string;
}

interface Report {
    logins: Array<{ userId: number; name: string; role: string | null; active: boolean; count: number; lastAt: string; lastIp: string | null }>;
    failures: Array<{ email: string; user: string | null; attempts: number; lockouts: number; lastAt: string; lastIp: string | null }>;
    inactive: Array<{ userId: number; name: string; email: string; role: string; pendingActivation: boolean; lastLogin: string | null; daysSince: number | null }>;
}

const props = defineProps<{
    layout: LayoutData;
    filters: Filters;
    filterErrors: Partial<Record<keyof Filters, string>>;
    report: Report | null;
}>();

const { t } = useTrans();

const form = reactive<Filters>({ ...props.filters });

function apply(): void {
    router.get(window.location.pathname, { ...form }, { preserveScroll: true });
}
</script>

<template>
    <AppLayout :layout="layout">
        <div class="mx-auto flex max-w-6xl flex-col gap-5 p-4 md:p-6">
            <p class="max-w-3xl text-sm leading-relaxed text-muted">
                {{ t('access_report.intro') }}
            </p>

            <form
                class="grid gap-4 rounded-[14px] border border-line bg-white p-5 md:grid-cols-[1fr_1fr_1fr_auto] md:items-start"
                @submit.prevent="apply"
            >
                <TextField
                    v-model="form.dal"
                    type="date"
                    :label="t('access_report.filters.from')"
                    :error="filterErrors.dal"
                />
                <TextField
                    v-model="form.al"
                    type="date"
                    :label="t('access_report.filters.to')"
                    :error="filterErrors.al"
                />
                <TextField
                    v-model="form.giorni"
                    inputmode="numeric"
                    :label="t('access_report.filters.days')"
                    :error="filterErrors.giorni"
                />
                <button
                    type="submit"
                    :class="[buttonClasses.primary, 'md:mt-7']"
                >
                    {{ t('access_report.filters.apply') }}
                </button>
            </form>

            <template v-if="report">
                <section
                    class="flex flex-col gap-2"
                    aria-labelledby="r07-failures"
                >
                    <h2
                        id="r07-failures"
                        class="text-base font-semibold text-ink"
                    >
                        {{ t('access_report.failures.title') }}
                    </h2>
                    <p class="text-sm text-muted">
                        {{ t('access_report.failures.hint') }}
                    </p>
                    <div class="overflow-hidden rounded-[14px] border border-line bg-white">
                        <p
                            v-if="report.failures.length === 0"
                            class="p-4 text-sm text-muted"
                        >
                            {{ t('access_report.failures.empty') }}
                        </p>
                        <template v-else>
                            <table class="hidden w-full text-left text-sm lg:table">
                                <thead class="border-b border-line bg-surface text-[13px] text-muted">
                                    <tr>
                                        <th
                                            v-for="column in ['email', 'user']"
                                            :key="column"
                                            scope="col"
                                            class="px-4 py-3 font-medium"
                                        >
                                            {{ t(`access_report.failures.${column}`) }}
                                        </th>
                                        <th
                                            v-for="column in ['attempts', 'lockouts']"
                                            :key="column"
                                            scope="col"
                                            class="px-3 py-3 text-right font-medium"
                                        >
                                            {{ t(`access_report.failures.${column}`) }}
                                        </th>
                                        <th
                                            v-for="column in ['last', 'ip']"
                                            :key="column"
                                            scope="col"
                                            class="px-4 py-3 font-medium"
                                        >
                                            {{ t(`access_report.failures.${column}`) }}
                                        </th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-line">
                                    <tr
                                        v-for="row in report.failures"
                                        :key="row.email"
                                    >
                                        <td class="px-4 py-3 font-mono text-[13px] break-all">
                                            {{ row.email }}
                                        </td>
                                        <td class="px-4 py-3">
                                            <span v-if="row.user">{{ row.user }}</span>
                                            <span
                                                v-else
                                                class="text-muted"
                                            >{{ t('access_report.failures.unknown') }}</span>
                                        </td>
                                        <td
                                            class="px-3 py-3 text-right font-mono"
                                            :class="{ 'font-semibold text-accent': row.lockouts > 0 }"
                                        >
                                            {{ row.attempts }}
                                        </td>
                                        <td
                                            class="px-3 py-3 text-right font-mono"
                                            :class="row.lockouts > 0 ? 'font-semibold text-accent' : 'text-muted'"
                                        >
                                            {{ row.lockouts }}
                                        </td>
                                        <td class="px-4 py-3 font-mono whitespace-nowrap">
                                            {{ row.lastAt }}
                                        </td>
                                        <td class="px-4 py-3 font-mono text-[13px]">
                                            {{ row.lastIp ?? '—' }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                            <ul class="divide-y divide-line lg:hidden">
                                <li
                                    v-for="row in report.failures"
                                    :key="row.email"
                                    class="flex flex-col gap-1 p-4 text-sm"
                                >
                                    <span class="font-mono text-[13px] break-all">{{ row.email }}</span>
                                    <span class="text-muted">{{ row.user ?? t('access_report.failures.unknown') }}</span>
                                    <span>
                                        {{ t('access_report.failures.attempts') }} {{ row.attempts }} ·
                                        {{ t('access_report.failures.lockouts') }} {{ row.lockouts }} ·
                                        {{ row.lastAt }} · {{ row.lastIp ?? '—' }}
                                    </span>
                                </li>
                            </ul>
                        </template>
                    </div>
                </section>

                <section
                    class="flex flex-col gap-2"
                    aria-labelledby="r07-logins"
                >
                    <h2
                        id="r07-logins"
                        class="text-base font-semibold text-ink"
                    >
                        {{ t('access_report.logins.title') }}
                    </h2>
                    <div class="overflow-hidden rounded-[14px] border border-line bg-white">
                        <p
                            v-if="report.logins.length === 0"
                            class="p-4 text-sm text-muted"
                        >
                            {{ t('access_report.logins.empty') }}
                        </p>
                        <template v-else>
                            <table class="hidden w-full text-left text-sm lg:table">
                                <thead class="border-b border-line bg-surface text-[13px] text-muted">
                                    <tr>
                                        <th
                                            v-for="column in ['user', 'role']"
                                            :key="column"
                                            scope="col"
                                            class="px-4 py-3 font-medium"
                                        >
                                            {{ t(`access_report.logins.${column}`) }}
                                        </th>
                                        <th
                                            scope="col"
                                            class="px-3 py-3 text-right font-medium"
                                        >
                                            {{ t('access_report.logins.count') }}
                                        </th>
                                        <th
                                            v-for="column in ['last', 'ip']"
                                            :key="column"
                                            scope="col"
                                            class="px-4 py-3 font-medium"
                                        >
                                            {{ t(`access_report.logins.${column}`) }}
                                        </th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-line">
                                    <tr
                                        v-for="row in report.logins"
                                        :key="row.userId"
                                    >
                                        <td class="px-4 py-3 font-medium">
                                            {{ row.name }}
                                            <span
                                                v-if="!row.active"
                                                class="ml-1 text-[13px] font-normal text-muted"
                                            >· {{ t('access_report.deactivated') }}</span>
                                        </td>
                                        <td class="px-4 py-3 text-muted">
                                            {{ row.role ?? '—' }}
                                        </td>
                                        <td class="px-3 py-3 text-right font-mono">
                                            {{ row.count }}
                                        </td>
                                        <td class="px-4 py-3 font-mono whitespace-nowrap">
                                            {{ row.lastAt }}
                                        </td>
                                        <td class="px-4 py-3 font-mono text-[13px]">
                                            {{ row.lastIp ?? '—' }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                            <ul class="divide-y divide-line lg:hidden">
                                <li
                                    v-for="row in report.logins"
                                    :key="row.userId"
                                    class="flex flex-col gap-1 p-4 text-sm"
                                >
                                    <span class="font-medium">{{ row.name }} <span class="font-normal text-muted">· {{ row.role ?? '—' }}</span></span>
                                    <span>{{ t('access_report.logins.count') }} {{ row.count }} · {{ row.lastAt }} · {{ row.lastIp ?? '—' }}</span>
                                </li>
                            </ul>
                        </template>
                    </div>
                </section>

                <section
                    class="flex flex-col gap-2"
                    aria-labelledby="r07-inactive"
                >
                    <h2
                        id="r07-inactive"
                        class="text-base font-semibold text-ink"
                    >
                        {{ t('access_report.inactive.title') }}
                    </h2>
                    <p class="text-sm text-muted">
                        {{ t('access_report.inactive.hint', { days: filters.giorni }) }}
                    </p>
                    <div class="overflow-hidden rounded-[14px] border border-line bg-white">
                        <p
                            v-if="report.inactive.length === 0"
                            class="p-4 text-sm text-muted"
                        >
                            {{ t('access_report.inactive.empty') }}
                        </p>
                        <ul
                            v-else
                            class="divide-y divide-line"
                        >
                            <li
                                v-for="row in report.inactive"
                                :key="row.userId"
                                class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 px-4 py-3 text-sm"
                            >
                                <span class="flex flex-col">
                                    <span class="font-medium text-ink">
                                        {{ row.name }}
                                        <span class="font-normal text-muted">· {{ row.role }}</span>
                                        <span
                                            v-if="row.pendingActivation"
                                            class="font-normal text-notice"
                                        >· {{ t('access_report.inactive.pending') }}</span>
                                    </span>
                                    <span class="text-[13px] break-all text-muted">{{ row.email }}</span>
                                </span>
                                <span class="font-mono whitespace-nowrap">
                                    <template v-if="row.lastLogin">{{ row.lastLogin }} · {{ row.daysSince }} {{ t('access_report.inactive.days').toLowerCase() }}</template>
                                    <span
                                        v-else
                                        class="font-sans text-muted"
                                    >{{ t('access_report.inactive.never') }}</span>
                                </span>
                            </li>
                        </ul>
                    </div>
                </section>
            </template>
        </div>
    </AppLayout>
</template>
