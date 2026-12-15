<script setup lang="ts">
import { Star } from '@lucide/vue';
import { useId } from 'vue';
import CheckboxField from '@/components/forms/CheckboxField.vue';
import { useTrans } from '@/composables/useTrans';

/**
 * "Richiesta speciale" of the agent (F10-02, D-532): the tick opens a free text, at most maxLength
 * characters, for what the standard configuration cannot say (options out of the standard, to be
 * perfected by whoever approves and written in the custom slide, D-533). One for the group: used in
 * the dictation panel, at step 2 and in the summary of the configurator. Read-only when the proposal
 * cannot be changed by this user.
 */
const props = withDefaults(
    defineProps<{
        maxLength: number;
        editable?: boolean;
        error?: string;
        compact?: boolean;
    }>(),
    { editable: true, error: undefined, compact: false },
);

const requested = defineModel<boolean>('requested', { required: true });
const text = defineModel<string>('text', { required: true });

const { t } = useTrans();
const id = useId();

const textareaClass =
    'min-h-28 w-full rounded-[10px] border border-line-strong bg-white px-3.5 py-2.5 text-[15px] text-ink outline-none focus:border-accent focus:ring-2 focus:ring-accent/20 disabled:cursor-not-allowed disabled:bg-surface disabled:text-muted';
</script>

<template>
    <section
        class="flex flex-col gap-3 rounded-[14px] border p-5 md:p-6"
        :class="requested ? 'border-notice-line bg-notice-soft/50' : 'border-line bg-white'"
        :aria-labelledby="`${id}-title`"
    >
        <div v-if="!props.compact">
            <h3
                :id="`${id}-title`"
                class="flex items-center gap-2 text-base font-semibold"
            >
                <Star
                    :size="18"
                    :stroke-width="2.2"
                    class="text-notice"
                    aria-hidden="true"
                />
                {{ t('proposals.special_request.title') }}
            </h3>
            <p class="mt-1 text-sm leading-relaxed text-muted">
                {{ t('proposals.special_request.intro') }}
            </p>
        </div>
        <span
            v-else
            :id="`${id}-title`"
            class="sr-only"
        >{{ t('proposals.special_request.title') }}</span>

        <CheckboxField
            v-model="requested"
            :label="t('proposals.special_request.tick')"
            :disabled="!props.editable"
        />

        <label
            v-if="requested"
            class="flex flex-col gap-1.5"
        >
            <span class="text-sm font-medium">{{ t('proposals.special_request.field') }}</span>
            <textarea
                v-model="text"
                :class="textareaClass"
                :maxlength="props.maxLength"
                :placeholder="t('proposals.special_request.placeholder')"
                :disabled="!props.editable"
                :aria-invalid="props.error ? 'true' : undefined"
            />
            <span class="flex flex-wrap justify-between gap-2 text-[13px] text-muted">
                <span>{{ t('proposals.special_request.help') }}</span>
                <span>{{ t('proposals.special_request.count', { count: String(text.length), max: String(props.maxLength) }) }}</span>
            </span>
            <span
                v-if="props.error"
                class="text-[13px] text-accent"
                role="alert"
            >{{ props.error }}</span>
        </label>
    </section>
</template>
