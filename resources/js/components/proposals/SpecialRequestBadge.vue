<script setup lang="ts">
import { Star } from '@lucide/vue';
import { useTrans } from '@/composables/useTrans';

/** Label "Richiesta speciale" of a group in the lists of whoever approves (F10-02, D-534). */
const { t } = useTrans();
</script>

<template>
    <span class="inline-flex w-fit items-center gap-1 rounded-full border border-notice-line bg-notice-soft px-2 py-0.5 text-xs font-semibold whitespace-nowrap text-notice">
        <Star
            :size="12"
            :stroke-width="2.4"
            aria-hidden="true"
        />
        {{ t('proposals.special_request.badge') }}
    </span>
</template>
