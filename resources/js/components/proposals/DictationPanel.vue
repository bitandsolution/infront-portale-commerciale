<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { CircleAlert, Mic, Sparkles, Square } from '@lucide/vue';
import { computed, onBeforeUnmount, ref } from 'vue';
import { buttonClasses } from '@/components/buttons';
import SpecialRequestField from '@/components/proposals/SpecialRequestField.vue';

/**
 * "Detta la proposta" on "Nuova proposta" (F10-01, D-531): the agent
 * speaks (Web Speech API of the browser, Italian) or writes the proposal; "Interpreta" sends the text
 * to the server, which translates it with Claude (or the simulated interpreter) into choices of the
 * configurator and shows them here; "Crea la bozza" creates the draft and opens the configuration
 * step. Prices, residuals and matches stay with the server, as everywhere in the configurator.
 */
export type DictationPanelConfig = {
    interpretUrl: string;
    applyUrl: string;
    maxLength: number;
    specialRequestMaxLength: number;
    aiConfigured: boolean;
    texts: Record<string, string>;
};

export type DictationOutcome = {
    text: string;
    source: string;
    isAi: boolean;
    client: string | null;
    season: string | null;
    period: string | null;
    clubs: Array<{ name: string; lines: string[] }>;
    notes: string[];
    canCreate: boolean;
};

type RecognitionResultList = ArrayLike<ArrayLike<{ transcript: string }> & { isFinal: boolean }>;
type Recognition = {
    lang: string;
    continuous: boolean;
    interimResults: boolean;
    start(): void;
    stop(): void;
    onresult: ((event: { resultIndex: number; results: RecognitionResultList }) => void) | null;
    onerror: ((event: { error: string }) => void) | null;
    onend: (() => void) | null;
};
type RecognitionConstructor = new () => Recognition;

const props = defineProps<{
    config: DictationPanelConfig;
    outcome: DictationOutcome | null;
    error?: string;
    specialError?: string;
}>();

const tx = (key: string): string => props.config.texts[key] ?? key;

const text = ref(props.outcome?.text ?? '');
const listening = ref(false);
const interpreting = ref(false);
const creating = ref(false);
const micProblem = ref('');
// F10-02 (D-532): the special request goes with the draft created by the dictation.
const specialRequested = ref(false);
const specialText = ref('');

const speechWindow = window as unknown as { SpeechRecognition?: RecognitionConstructor; webkitSpeechRecognition?: RecognitionConstructor };
const RecognitionClass = speechWindow.SpeechRecognition ?? speechWindow.webkitSpeechRecognition;
const speechAvailable = RecognitionClass !== undefined;
let recognition: Recognition | null = null;
let committed = '';

function listen(): void {
    if (!RecognitionClass) {
        micProblem.value = tx('no_speech');

        return;
    }

    micProblem.value = '';
    committed = text.value.trim() === '' ? '' : `${text.value.trim()} `;
    recognition = new RecognitionClass();
    recognition.lang = 'it-IT';
    recognition.continuous = true;
    recognition.interimResults = true;
    recognition.onresult = (event) => {
        let interim = '';

        for (let index = event.resultIndex; index < event.results.length; index++) {
            const result = event.results[index];
            const transcript = result?.[0]?.transcript ?? '';

            if (result?.isFinal) {
                committed += `${transcript.trim()} `;
            } else {
                interim += transcript;
            }
        }

        text.value = `${committed}${interim}`.slice(0, props.config.maxLength);
    };
    recognition.onerror = (event) => {
        if (event.error === 'not-allowed' || event.error === 'service-not-allowed' || event.error === 'audio-capture') {
            micProblem.value = tx('mic_denied');
        }
    };
    recognition.onend = () => {
        listening.value = false;
        text.value = text.value.trim();
    };
    recognition.start();
    listening.value = true;
}

function stop(): void {
    recognition?.stop();
}

onBeforeUnmount(() => recognition?.stop());

const canInterpret = computed(() => text.value.trim() !== '' && !interpreting.value && !creating.value);

function interpret(): void {
    if (!canInterpret.value) {
        return;
    }

    stop();
    router.post(
        props.config.interpretUrl,
        { text: text.value.trim() },
        {
            preserveScroll: true,
            preserveState: true,
            only: ['dictation', 'errors', 'flash'],
            onStart: () => (interpreting.value = true),
            onFinish: () => (interpreting.value = false),
        },
    );
}

function create(): void {
    creating.value = true;
    // A new draft is a new page: like "Nuova proposta" → client (F4-03), the configurator is remounted
    // with the fields of the draft, never with the empty ones of "Nuova proposta".
    router.post(
        props.config.applyUrl,
        { special_request: { requested: specialRequested.value, text: specialText.value } },
        { preserveState: false, onFinish: () => (creating.value = false) },
    );
}

const textareaClass =
    'min-h-28 w-full rounded-[10px] border border-line-strong bg-white px-3.5 py-2.5 text-[15px] text-ink outline-none focus:border-accent focus:ring-2 focus:ring-accent/20 disabled:cursor-not-allowed disabled:bg-surface disabled:text-muted';
</script>

<template>
    <section
        class="flex flex-col gap-4 rounded-[14px] border border-accent/30 bg-white p-5 md:p-6"
        aria-labelledby="dictation-title"
    >
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h3
                    id="dictation-title"
                    class="flex items-center gap-2 text-base font-semibold"
                >
                    <Sparkles
                        :size="18"
                        :stroke-width="2.2"
                        class="text-accent"
                        aria-hidden="true"
                    />
                    {{ tx('title') }}
                    <span class="rounded-full bg-accent-soft px-2 py-0.5 text-xs font-semibold text-accent">{{ tx('badge') }}</span>
                </h3>
                <p class="mt-1 text-sm leading-relaxed text-muted">
                    {{ tx('intro') }}
                </p>
            </div>
            <button
                v-if="!listening"
                type="button"
                :class="buttonClasses.secondary"
                :disabled="interpreting || creating"
                :title="speechAvailable ? undefined : tx('no_speech')"
                @click="listen"
            >
                <Mic
                    :size="18"
                    :stroke-width="2.2"
                    aria-hidden="true"
                />
                {{ tx('listen') }}
            </button>
            <button
                v-else
                type="button"
                :class="buttonClasses.danger"
                @click="stop"
            >
                <Square
                    :size="16"
                    :stroke-width="2.4"
                    aria-hidden="true"
                />
                {{ tx('stop') }}
            </button>
        </div>

        <label class="flex flex-col gap-1.5">
            <span class="text-sm font-medium">{{ tx('field') }}</span>
            <textarea
                v-model="text"
                :class="textareaClass"
                :maxlength="config.maxLength"
                :placeholder="tx('placeholder')"
                :disabled="interpreting || creating"
                :aria-invalid="error ? 'true' : undefined"
                @keydown.ctrl.enter="interpret"
                @keydown.meta.enter="interpret"
            />
            <span
                v-if="listening"
                class="flex items-center gap-2 text-sm text-accent"
                aria-live="polite"
            >
                <span class="size-2 animate-pulse rounded-full bg-accent" />
                {{ tx('listening') }}
            </span>
            <span
                v-if="micProblem"
                class="text-sm text-notice"
                role="status"
            >{{ micProblem }}</span>
            <span
                v-if="error"
                class="text-sm text-accent"
                role="alert"
            >{{ error }}</span>
        </label>

        <div class="flex flex-wrap items-center gap-3">
            <button
                type="button"
                :class="buttonClasses.primary"
                :disabled="!canInterpret"
                @click="interpret"
            >
                <Sparkles
                    :size="18"
                    :stroke-width="2.2"
                    aria-hidden="true"
                />
                {{ interpreting ? tx('interpreting') : tx('interpret') }}
            </button>
            <span class="text-xs text-muted">{{ config.aiConfigured ? tx('mode_ai') : tx('mode_simulated') }}</span>
        </div>

        <div
            v-if="outcome"
            class="flex flex-col gap-3 rounded-[12px] border border-line bg-surface p-4"
            aria-live="polite"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h4 class="text-sm font-semibold">
                    {{ tx('result_title') }}
                </h4>
                <span
                    class="rounded-full px-2 py-0.5 text-xs font-semibold"
                    :class="outcome.isAi ? 'bg-accent-soft text-accent' : 'bg-white text-muted'"
                >{{ outcome.source }}</span>
            </div>
            <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[max-content_1fr]">
                <dt class="text-muted">
                    {{ tx('client') }}
                </dt>
                <dd :class="outcome.client ? 'font-medium' : 'text-notice'">
                    {{ outcome.client ?? tx('none') }}
                </dd>
                <dt class="text-muted">
                    {{ tx('season') }}
                </dt>
                <dd>{{ outcome.period ? `${outcome.season ?? tx('none')}, ${outcome.period}` : (outcome.season ?? tx('none')) }}</dd>
                <dt class="text-muted">
                    {{ tx('clubs') }}
                </dt>
                <dd>
                    <span
                        v-if="outcome.clubs.length === 0"
                        class="text-notice"
                    >{{ tx('none') }}</span>
                    <ul
                        v-else
                        class="flex flex-col gap-2"
                    >
                        <li
                            v-for="club in outcome.clubs"
                            :key="club.name"
                        >
                            <span class="font-medium">{{ club.name }}</span>
                            <span class="text-ink-soft"> · {{ club.lines.length > 0 ? club.lines.join(' · ') : tx('nothing') }}</span>
                        </li>
                    </ul>
                </dd>
            </dl>
            <div
                v-if="outcome.notes.length > 0"
                class="rounded-[10px] bg-notice-soft p-3 text-sm"
            >
                <p class="flex items-center gap-2 font-semibold text-notice">
                    <CircleAlert
                        :size="16"
                        :stroke-width="2.2"
                        aria-hidden="true"
                    />
                    {{ tx('notes') }}
                </p>
                <ul class="mt-1 list-disc pl-6">
                    <li
                        v-for="note in outcome.notes"
                        :key="note"
                    >
                        {{ note }}
                    </li>
                </ul>
            </div>
            <SpecialRequestField
                v-model:requested="specialRequested"
                v-model:text="specialText"
                :max-length="config.specialRequestMaxLength"
                :error="specialError"
            />
            <p
                v-if="!outcome.canCreate"
                class="text-sm text-notice"
            >
                {{ tx('needs_client') }}
            </p>
            <div class="flex flex-wrap items-center gap-3">
                <button
                    type="button"
                    :class="buttonClasses.primary"
                    :disabled="!outcome.canCreate || creating"
                    @click="create"
                >
                    {{ creating ? tx('creating') : tx('create') }}
                </button>
                <span class="text-xs text-muted">{{ tx('check') }}</span>
            </div>
        </div>
    </section>
</template>
