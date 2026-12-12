<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Clapperboard, Download, RefreshCw } from '@lucide/vue';
import { onBeforeUnmount, ref, watch } from 'vue';
import { buttonClasses } from '@/components/buttons';

/**
 * Prototype (demo of 14/12/2026, only with REEL_ENABLED): video reel of the approved proposal, made
 * on the queue of the documents. While it is queued or rendering the page asks again every few
 * seconds (prop "reel" only). Texts come with the prop, from lang/it/reel.php.
 */
export type ReelPanelData = {
    status: 'queued' | 'rendering' | 'ready' | 'failed' | null;
    pending: boolean;
    generateUrl: string;
    videoUrl: string | null;
    downloadUrl: string | null;
    texts: Record<string, string>;
};

const props = defineProps<{ reel: ReelPanelData }>();

const POLL_MILLISECONDS = 4000;
let pollTimer: ReturnType<typeof setTimeout> | undefined;

function schedulePoll(): void {
    clearTimeout(pollTimer);

    if (!props.reel.pending) {
        return;
    }

    pollTimer = setTimeout(() => {
        router.reload({ only: ['reel'], onFinish: schedulePoll });
    }, POLL_MILLISECONDS);
}

watch(() => props.reel.pending, schedulePoll, { immediate: true });
onBeforeUnmount(() => clearTimeout(pollTimer));

const processing = ref(false);

function generate(): void {
    processing.value = true;
    router.post(props.reel.generateUrl, {}, {
        preserveScroll: true,
        onFinish: () => {
            processing.value = false;
        },
    });
}
</script>

<template>
    <section class="flex flex-col gap-4 rounded-[14px] border border-line bg-white p-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="flex items-center gap-2 text-base font-semibold text-ink">
                <Clapperboard
                    :size="18"
                    :stroke-width="2"
                    aria-hidden="true"
                />
                {{ reel.texts.title }}
            </h2>
            <div class="flex flex-wrap gap-2">
                <a
                    v-if="reel.downloadUrl"
                    :href="reel.downloadUrl"
                    :class="buttonClasses.secondary"
                >
                    <Download
                        :size="18"
                        :stroke-width="2"
                        aria-hidden="true"
                    />
                    {{ reel.texts.download }}
                </a>
                <button
                    v-if="!reel.pending"
                    type="button"
                    :class="reel.videoUrl ? buttonClasses.secondary : buttonClasses.primary"
                    :disabled="processing"
                    @click="generate"
                >
                    <RefreshCw
                        :size="18"
                        :stroke-width="2"
                        aria-hidden="true"
                    />
                    {{ reel.status === null ? reel.texts.generate : reel.texts.regenerate }}
                </button>
            </div>
        </div>
        <p
            v-if="!reel.videoUrl"
            class="text-sm text-muted"
        >
            {{ reel.pending ? reel.texts[reel.status ?? 'queued'] : reel.status === 'failed' ? reel.texts.failed : reel.texts.hint }}
        </p>
        <video
            v-if="reel.videoUrl"
            :key="reel.videoUrl"
            :src="reel.videoUrl"
            class="w-full rounded-[10px] bg-black"
            controls
            playsinline
            preload="metadata"
        />
    </section>
</template>
