<script setup lang="ts">
import { Eye, RotateCcw, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import { buttonClasses } from '@/components/buttons';
import TextField from '@/components/forms/TextField.vue';
import { useTrans } from '@/composables/useTrans';
import type { LayoutOptionValues, SlideFormOptions } from '@/types';

/**
 * Options of the layout of a dynamic slide (D-250, D-509…D-513): box of the logo and colour of the
 * date for the cover, accent and text colour for the club recap, text colour for the network recap.
 * Empty fields take the default shown under them. "Anteprima" asks the server for the slide drawn with
 * sample data and the values of the form, even if not saved (D-512). The rules are on the server.
 */
const props = defineProps<{
    keys: string[];
    config: SlideFormOptions['layoutOptions'];
    previewUrl: string | null;
    slideTitle: string;
    errors: Record<string, string | undefined>;
    disabled: boolean;
}>();

const values = defineModel<LayoutOptionValues>({ required: true });

const { t } = useTrans();

const boxFields = ['logo_left', 'logo_top', 'logo_width', 'logo_height'] as const;
const hasBox = computed(() => props.keys.includes('logo_box'));
const colorFields = computed(() => (['date_color', 'accent_color', 'text_color'] as const).filter((field) => props.keys.includes(field)));

const logoDefault = computed(() => {
    const [left, top, width, height] = props.config.defaults.logoBoxes.club;
    const [networkLeft, networkTop, networkWidth, networkHeight] = props.config.defaults.logoBoxes.network;

    return t('content.form.layout_options.logo_default', {
        left: String(left),
        top: String(top),
        width: String(width),
        height: String(height),
        network_left: String(networkLeft),
        network_top: String(networkTop),
        network_width: String(networkWidth),
        network_height: String(networkHeight),
    });
});

function colorHelp(field: 'date_color' | 'accent_color' | 'text_color'): string {
    const defaults = props.config.defaults;
    if (field === 'accent_color') {
        return t('content.form.layout_options.accent_default', { color: defaults.accentColor });
    }
    if (field === 'text_color') {
        return t('content.form.layout_options.text_default', { color: defaults.textColor });
    }

    return t('content.form.layout_options.color_default', { color: defaults.dateColor });
}

function colorDefault(field: 'date_color' | 'accent_color' | 'text_color'): string {
    const defaults = props.config.defaults;

    return field === 'accent_color' ? defaults.accentColor : field === 'text_color' ? defaults.textColor : defaults.dateColor;
}

/** The colour shown by the picker: the field when valid, the default otherwise. */
function pickerValue(field: 'date_color' | 'accent_color' | 'text_color'): string {
    const value = values.value[field];

    return /^#[0-9A-Fa-f]{6}$/.test(value) ? value : colorDefault(field);
}

function setField(field: keyof LayoutOptionValues, value: string): void {
    values.value = { ...values.value, [field]: value };
}

function reset(): void {
    values.value = { logo_left: '', logo_top: '', logo_width: '', logo_height: '', date_color: '', accent_color: '', text_color: '' };
}

function error(field: string): string | undefined {
    return props.errors[`layout_options.${field}`];
}

const previewSrc = ref<string | null>(null);
const previewState = ref<'idle' | 'loading' | 'ready' | 'error'>('idle');

function showPreview(): void {
    if (props.previewUrl === null) {
        return;
    }
    const query = new URLSearchParams();
    for (const [field, value] of Object.entries(values.value)) {
        if (value !== '') {
            query.set(`layout_options[${field}]`, value);
        }
    }
    query.set('t', String(Date.now()));
    previewState.value = 'loading';
    previewSrc.value = `${props.previewUrl}?${query.toString()}`;
}

function closePreview(): void {
    previewSrc.value = null;
    previewState.value = 'idle';
}
</script>

<template>
    <section
        class="flex flex-col gap-4 border-t border-line pt-5"
        aria-labelledby="slide-layout-options"
    >
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="max-w-2xl">
                <h3
                    id="slide-layout-options"
                    class="text-base font-semibold"
                >
                    {{ t('content.form.layout_options.title') }}
                </h3>
                <p class="mt-1 text-sm leading-relaxed text-muted">
                    {{ t('content.form.layout_options.intro') }}
                </p>
            </div>
            <button
                v-if="!disabled"
                type="button"
                :class="buttonClasses.secondary"
                @click="reset"
            >
                <RotateCcw
                    :size="16"
                    :stroke-width="2"
                    aria-hidden="true"
                />
                {{ t('content.form.layout_options.reset') }}
            </button>
        </div>

        <fieldset
            v-if="hasBox"
            class="flex flex-col gap-2"
        >
            <legend class="mb-1.5 text-sm font-medium text-ink">
                {{ t('content.form.layout_options.logo_box') }}
            </legend>
            <p class="text-[13px] text-muted">
                {{ t('content.form.layout_options.logo_box_help') }}
            </p>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <TextField
                    v-for="field in boxFields"
                    :key="field"
                    :model-value="values[field]"
                    :label="t(`content.form.layout_options.${field}`)"
                    inputmode="numeric"
                    autocomplete="off"
                    :error="error(field)"
                    @update:model-value="(value: string) => setField(field, value)"
                />
            </div>
            <p
                v-if="error('logo_box')"
                class="text-[13px] leading-snug text-accent"
            >
                {{ error('logo_box') }}
            </p>
            <p class="text-[13px] text-muted">
                {{ logoDefault }}
            </p>
        </fieldset>

        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
            <div
                v-for="field in colorFields"
                :key="field"
                class="flex flex-col gap-1.5"
            >
                <div class="flex items-end gap-2">
                    <div class="flex-1">
                        <TextField
                            :model-value="values[field]"
                            :label="t(`content.form.layout_options.${field}`)"
                            autocomplete="off"
                            :error="error(field)"
                            @update:model-value="(value: string) => setField(field, value.trim().toUpperCase())"
                        />
                    </div>
                    <input
                        type="color"
                        class="mb-0 h-11 w-14 shrink-0 cursor-pointer rounded-[10px] border border-line-strong bg-white p-1 disabled:cursor-not-allowed"
                        :class="error(field) ? 'mb-[22px]' : ''"
                        :value="pickerValue(field)"
                        :aria-label="t('content.form.layout_options.pick_color', { field: t(`content.form.layout_options.${field}`) })"
                        :disabled="disabled"
                        @input="setField(field, ($event.target as HTMLInputElement).value.toUpperCase())"
                    >
                </div>
                <p class="text-[13px] text-muted">
                    {{ colorHelp(field) }}
                </p>
            </div>
        </div>

        <div class="flex flex-col gap-2">
            <template v-if="previewUrl">
                <div class="flex flex-wrap items-center gap-3">
                    <button
                        type="button"
                        :class="buttonClasses.secondary"
                        :disabled="previewState === 'loading'"
                        @click="showPreview"
                    >
                        <Eye
                            :size="16"
                            :stroke-width="2"
                            aria-hidden="true"
                        />
                        {{ t('content.form.layout_options.preview') }}
                    </button>
                    <span class="text-[13px] text-muted">{{ t('content.form.layout_options.preview_hint') }}</span>
                </div>
                <p
                    v-if="previewState === 'loading'"
                    role="status"
                    class="text-sm text-muted"
                >
                    {{ t('content.form.layout_options.preview_loading') }}
                </p>
                <p
                    v-if="previewState === 'error'"
                    role="alert"
                    class="rounded-[10px] bg-accent-soft px-3 py-2 text-sm text-accent-strong"
                >
                    {{ t('content.form.layout_options.preview_error') }}
                </p>
                <div
                    v-if="previewSrc"
                    v-show="previewState === 'ready'"
                    class="relative"
                >
                    <img
                        :src="previewSrc"
                        :alt="t('content.form.layout_options.preview_alt', { slide: slideTitle })"
                        class="aspect-video w-full rounded-[10px] border border-line bg-surface object-contain"
                        @load="previewState = 'ready'"
                        @error="previewState = 'error'"
                    >
                    <button
                        type="button"
                        class="absolute top-2 right-2 inline-flex size-11 items-center justify-center rounded-full bg-white/90 text-ink shadow focus-visible:outline-2 focus-visible:outline-accent"
                        :aria-label="t('content.form.layout_options.close_preview')"
                        @click="closePreview"
                    >
                        <X
                            :size="18"
                            :stroke-width="2"
                            aria-hidden="true"
                        />
                    </button>
                </div>
            </template>
            <p
                v-else
                class="text-[13px] text-muted"
            >
                {{ t('content.form.layout_options.preview_after_save') }}
            </p>
        </div>
    </section>
</template>
