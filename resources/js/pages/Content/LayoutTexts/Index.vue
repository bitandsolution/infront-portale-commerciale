<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { RotateCcw } from '@lucide/vue';
import { reactive, ref, watch } from 'vue';
import { buttonClasses } from '@/components/buttons';
import { useTrans } from '@/composables/useTrans';
import AppLayout from '@/layouts/AppLayout.vue';
import type { LayoutData } from '@/types';

/**
 * Fixed texts of the layouts (D-124, D-202, D-518; F7-01): one section per layout with a field per
 * text, its placeholders, the length and the default. All the texts are saved together; the server
 * validates them and sends the saved texts back.
 */
interface LayoutTextRow {
    name: string;
    label: string;
    help: string;
    placeholders: string[];
    maxLength: number;
    body: string;
    default: string;
    updatedAt: string | null;
    updatedBy: string | null;
}

const props = defineProps<{
    layout: LayoutData;
    groups: { code: string; label: string; texts: LayoutTextRow[] }[];
    saveUrl: string;
}>();

const { t } = useTrans();

function draftFromProps(): Record<string, string> {
    const draft: Record<string, string> = {};
    for (const group of props.groups) {
        for (const text of group.texts) {
            draft[text.name] = text.body;
        }
    }

    return draft;
}

const form = reactive<Record<string, string>>(draftFromProps());
const errors = ref<Record<string, string>>({});
const saving = ref(false);

// After a save the server sends the saved texts: the form starts again from them.
watch(() => props.groups, () => Object.assign(form, draftFromProps()));

function errorOf(name: string): string | undefined {
    return errors.value[`texts.${name}`];
}

function status(text: LayoutTextRow): string {
    if (text.updatedAt === null) {
        return t('content.layout_texts.never');
    }

    return t('content.layout_texts.updated_by', { date: text.updatedAt, name: text.updatedBy ?? '' });
}

function save(): void {
    const texts: Record<string, string> = {};
    for (const [name, body] of Object.entries(form)) {
        texts[name] = body.trim();
    }

    saving.value = true;
    router.put(props.saveUrl, { texts }, {
        preserveScroll: true,
        onSuccess: () => {
            errors.value = {};
        },
        onError: (received) => {
            errors.value = received;
        },
        onFinish: () => {
            saving.value = false;
        },
    });
}
</script>

<template>
    <AppLayout :layout="layout">
        <div class="mx-auto flex max-w-4xl flex-col gap-5 p-4 md:p-6">
            <h1 class="text-xl font-semibold">
                {{ t('menu.content_layout_texts') }}
            </h1>
            <p class="text-sm leading-relaxed text-muted">
                {{ t('content.layout_texts.intro') }}
            </p>

            <form
                class="flex flex-col gap-5"
                @submit.prevent="save()"
            >
                <section
                    v-for="group in groups"
                    :key="group.code"
                    class="rounded-[14px] border border-line bg-white"
                >
                    <header class="border-b border-line px-4 py-3">
                        <h2 class="text-base font-semibold">
                            {{ group.label }}
                        </h2>
                    </header>

                    <div class="flex flex-col divide-y divide-skeleton">
                        <div
                            v-for="text in group.texts"
                            :key="text.name"
                            class="flex flex-col gap-2 px-4 py-4"
                        >
                            <label
                                :for="`layout-text-${text.name}`"
                                class="text-sm font-semibold"
                            >
                                {{ text.label }}
                            </label>
                            <p
                                :id="`layout-text-help-${text.name}`"
                                class="text-xs leading-relaxed text-muted"
                            >
                                {{ text.help }}
                                <template v-if="text.placeholders.length > 0">
                                    {{ t('content.layout_texts.placeholders', { placeholders: text.placeholders.join(', ') }) }}
                                </template>
                            </p>
                            <textarea
                                :id="`layout-text-${text.name}`"
                                v-model="form[text.name]"
                                rows="2"
                                :maxlength="text.maxLength"
                                class="w-full rounded-lg border border-line-strong bg-white px-3 py-2 text-sm focus-visible:outline-2 focus-visible:outline-accent disabled:bg-surface disabled:text-muted"
                                :aria-invalid="errorOf(text.name) !== undefined"
                                :aria-describedby="errorOf(text.name) ? `layout-text-error-${text.name} layout-text-help-${text.name}` : `layout-text-help-${text.name}`"
                                :disabled="saving"
                            />
                            <p
                                v-if="errorOf(text.name)"
                                :id="`layout-text-error-${text.name}`"
                                class="text-xs text-accent"
                            >
                                {{ errorOf(text.name) }}
                            </p>
                            <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-ink-soft">
                                <span>{{ status(text) }} · {{ t('content.layout_texts.length', { count: String((form[text.name] ?? '').length), max: String(text.maxLength) }) }}</span>
                                <button
                                    v-if="(form[text.name] ?? '') !== text.default"
                                    type="button"
                                    class="inline-flex min-h-11 items-center gap-1.5 font-medium text-ink-soft hover:text-ink focus-visible:outline-2 focus-visible:outline-accent"
                                    :aria-label="t('content.layout_texts.restore_label', { name: text.label })"
                                    :title="t('content.layout_texts.default', { text: text.default })"
                                    :disabled="saving"
                                    @click="form[text.name] = text.default"
                                >
                                    <RotateCcw
                                        :size="14"
                                        :stroke-width="2"
                                        aria-hidden="true"
                                    />
                                    {{ t('content.layout_texts.restore') }}
                                </button>
                            </div>
                        </div>
                    </div>
                </section>

                <button
                    type="submit"
                    class="self-start"
                    :class="buttonClasses.primary"
                    :disabled="saving"
                >
                    {{ saving ? t('content.layout_texts.saving') : t('content.layout_texts.save') }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
