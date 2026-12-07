<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight, ScrollText } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import { buttonClasses } from '@/components/buttons';
import SelectField from '@/components/forms/SelectField.vue';
import TextField from '@/components/forms/TextField.vue';
import EmptyState from '@/components/states/EmptyState.vue';
import { useTrans } from '@/composables/useTrans';
import AppLayout from '@/layouts/AppLayout.vue';
import type { AuditFilterOptions, AuditFilterValues, AuditPage, LayoutData } from '@/types';

/**
 * Audit page (M10 RB-A3, RB-A4; D-524): every event, the newest first, 50 per page, with the
 * filters in the address (dal, al, utente, area, azione, oggetto, id, gruppo, pagina). Read only.
 * Each row opens its details: values before and after, reason, IP, code of the request.
 * Table from 1024 px, cards below.
 */
const props = defineProps<{
    layout: LayoutData;
    filters: AuditFilterValues;
    filterErrors: Partial<Record<keyof AuditFilterValues, string>>;
    events: AuditPage | null;
    options: AuditFilterOptions;
    filtered: boolean;
}>();

const { t } = useTrans();

const form = reactive<AuditFilterValues>({ ...props.filters });
const open = ref<Set<number>>(new Set());

const actions = computed(() => props.options.actions.filter((action) => form.area === '' || action.area === form.area));

watch(() => form.area, () => {
    if (form.azione !== '' && !actions.value.some((action) => action.value === form.azione)) {
        form.azione = '';
    }
});

function query(extra: Partial<AuditFilterValues> = {}): Record<string, string> {
    const values: Record<string, string> = {};

    for (const [key, value] of Object.entries({ ...form, ...extra })) {
        if (value !== '' && !(key === 'id' && !(extra.oggetto ?? form.oggetto))) {
            values[key] = value;
        }
    }

    return values;
}

function apply(): void {
    router.get(window.location.pathname, query(), { preserveScroll: true, preserveState: false });
}

function reset(): void {
    router.get(window.location.pathname, {}, { preserveScroll: true });
}

function goTo(page: number): void {
    router.get(window.location.pathname, { ...query(props.filters), pagina: String(page) }, { preserveScroll: false });
}

function toggle(id: number): void {
    const next = new Set(open.value);

    if (next.has(id)) {
        next.delete(id);
    } else {
        next.add(id);
    }

    open.value = next;
}

const count = computed(() => {
    if (!props.events || props.events.total === 0) {
        return '';
    }

    return props.events.total === 1
        ? t('audit.count_one')
        : t('audit.count', { first: String(props.events.from), last: String(props.events.to), count: props.events.total.toLocaleString('it-IT') });
});
</script>

<template>
    <AppLayout :layout="layout">
        <div class="mx-auto flex max-w-7xl flex-col gap-5 p-4 md:p-6">
            <p class="max-w-3xl text-sm leading-relaxed text-muted">
                {{ t('audit.intro') }}
            </p>

            <form
                class="flex flex-col gap-4 rounded-[14px] border border-line bg-white p-5"
                @submit.prevent="apply"
            >
                <h2 class="text-base font-semibold text-ink">
                    {{ t('audit.filters.title') }}
                </h2>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <TextField
                        v-model="form.dal"
                        type="date"
                        :label="t('audit.filters.from')"
                        :error="filterErrors.dal"
                    />
                    <TextField
                        v-model="form.al"
                        type="date"
                        :label="t('audit.filters.to')"
                        :error="filterErrors.al"
                    />
                    <SelectField
                        v-model="form.utente"
                        :label="t('audit.filters.user')"
                        :options="options.users"
                        :placeholder="t('audit.filters.all')"
                    />
                    <SelectField
                        v-model="form.area"
                        :label="t('audit.filters.area')"
                        :options="options.areas"
                        :placeholder="t('audit.filters.all_areas')"
                    />
                    <SelectField
                        v-model="form.azione"
                        :label="t('audit.filters.action')"
                        :options="actions"
                        :placeholder="t('audit.filters.all_actions')"
                    />
                    <SelectField
                        v-model="form.oggetto"
                        :label="t('audit.filters.object')"
                        :options="options.objects"
                        :placeholder="t('audit.filters.all')"
                    />
                    <TextField
                        v-model="form.id"
                        :label="t('audit.filters.object_id')"
                        inputmode="numeric"
                        :disabled="form.oggetto === ''"
                    />
                </div>
                <div class="flex flex-wrap items-center justify-end gap-2">
                    <button
                        type="submit"
                        :class="buttonClasses.primary"
                    >
                        {{ t('audit.filters.apply') }}
                    </button>
                    <button
                        v-if="filtered || filters.gruppo !== ''"
                        type="button"
                        :class="buttonClasses.secondary"
                        @click="reset"
                    >
                        {{ t('audit.filters.reset') }}
                    </button>
                </div>
                <p
                    v-if="filters.gruppo !== ''"
                    class="text-sm text-muted"
                >
                    {{ t('audit.filters.group') }}
                </p>
            </form>

            <div
                v-if="events"
                class="flex flex-col gap-3"
            >
                <p
                    v-if="count"
                    class="text-sm text-muted"
                >
                    {{ count }}
                </p>

                <div class="overflow-hidden rounded-[14px] border border-line bg-white">
                    <EmptyState
                        v-if="events.rows.length === 0"
                        :title="t('audit.empty_title')"
                        :message="filtered ? t('audit.empty_filtered') : t('audit.empty_message')"
                    >
                        <template #icon>
                            <ScrollText
                                :size="34"
                                :stroke-width="1.6"
                                aria-hidden="true"
                            />
                        </template>
                    </EmptyState>

                    <ul
                        v-else
                        class="divide-y divide-line text-sm"
                    >
                        <li
                            v-for="event in events.rows"
                            :key="event.id"
                            class="px-4 py-3"
                        >
                            <div class="grid gap-1 lg:grid-cols-[10rem_14rem_1fr_1fr_auto] lg:items-start lg:gap-4">
                                <span class="font-mono text-[13px] text-muted">{{ event.at }}</span>
                                <span class="text-ink">{{ event.user }}</span>
                                <span>
                                    <span class="font-medium text-ink">{{ event.action }}</span>
                                    <span class="block text-[13px] text-muted">{{ event.area }}</span>
                                </span>
                                <span class="min-w-0">
                                    <template v-if="event.object">
                                        <Link
                                            v-if="event.objectUrl"
                                            :href="event.objectUrl"
                                            class="text-accent underline-offset-2 hover:underline"
                                        >{{ event.object }}</Link>
                                        <span v-else>{{ event.object }}</span>
                                    </template>
                                    <span v-else>—</span>
                                    <span
                                        v-if="event.objectType"
                                        class="block text-[13px] text-muted"
                                    >{{ event.objectType }}<template v-if="event.objectId"> · {{ event.objectId }}</template></span>
                                </span>
                                <button
                                    type="button"
                                    class="min-h-11 justify-self-start rounded-[10px] px-3 text-[13px] font-medium text-accent hover:bg-surface lg:justify-self-end"
                                    :aria-expanded="open.has(event.id)"
                                    @click="toggle(event.id)"
                                >
                                    {{ open.has(event.id) ? t('audit.hide_details') : t('audit.show_details') }}
                                </button>
                            </div>

                            <div
                                v-if="open.has(event.id)"
                                class="mt-3 flex flex-col gap-3 rounded-[10px] bg-surface p-4"
                            >
                                <table
                                    v-if="event.changes.length > 0"
                                    class="w-full text-left text-[13px]"
                                >
                                    <thead class="text-muted">
                                        <tr>
                                            <th
                                                scope="col"
                                                class="py-1 pr-4 font-medium"
                                            >
                                                {{ t('audit.field') }}
                                            </th>
                                            <th
                                                scope="col"
                                                class="py-1 pr-4 font-medium"
                                            >
                                                {{ t('audit.before') }}
                                            </th>
                                            <th
                                                scope="col"
                                                class="py-1 font-medium"
                                            >
                                                {{ t('audit.after') }}
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr
                                            v-for="change in event.changes"
                                            :key="change.field"
                                            class="align-top"
                                        >
                                            <td class="py-1 pr-4 font-mono">
                                                {{ change.field }}
                                            </td>
                                            <td class="py-1 pr-4 break-all">
                                                {{ change.before ?? '—' }}
                                            </td>
                                            <td class="py-1 break-all">
                                                {{ change.after ?? '—' }}
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                                <p
                                    v-else
                                    class="text-[13px] text-muted"
                                >
                                    {{ t('audit.no_details') }}
                                </p>
                                <dl class="grid gap-1 text-[13px] sm:grid-cols-[12rem_1fr]">
                                    <template v-if="event.reason">
                                        <dt class="text-muted">
                                            {{ t('audit.reason') }}
                                        </dt>
                                        <dd>{{ event.reason }}</dd>
                                    </template>
                                    <template v-if="event.ip">
                                        <dt class="text-muted">
                                            {{ t('audit.ip') }}
                                        </dt>
                                        <dd class="font-mono">
                                            {{ event.ip }}
                                        </dd>
                                    </template>
                                    <template v-if="event.request">
                                        <dt class="text-muted">
                                            {{ t('audit.request') }}
                                        </dt>
                                        <dd class="font-mono">
                                            {{ event.request }}
                                        </dd>
                                    </template>
                                </dl>
                            </div>
                        </li>
                    </ul>
                </div>

                <nav
                    v-if="events.lastPage > 1"
                    class="flex items-center justify-between gap-3"
                    :aria-label="t('audit.page', { page: String(events.page), last: String(events.lastPage) })"
                >
                    <button
                        type="button"
                        :class="buttonClasses.secondary"
                        :disabled="events.page <= 1"
                        @click="goTo(events.page - 1)"
                    >
                        <ChevronLeft
                            :size="18"
                            aria-hidden="true"
                        />
                        {{ t('audit.previous') }}
                    </button>
                    <span class="text-sm text-muted">{{ t('audit.page', { page: String(events.page), last: String(events.lastPage) }) }}</span>
                    <button
                        type="button"
                        :class="buttonClasses.secondary"
                        :disabled="events.page >= events.lastPage"
                        @click="goTo(events.page + 1)"
                    >
                        {{ t('audit.next') }}
                        <ChevronRight
                            :size="18"
                            aria-hidden="true"
                        />
                    </button>
                </nav>
            </div>
        </div>
    </AppLayout>
</template>
