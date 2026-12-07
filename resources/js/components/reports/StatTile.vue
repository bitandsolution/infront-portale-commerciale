<script setup lang="ts">
/**
 * Number of a report or a dashboard (M10 §5; D-521): label, value in large type, optional hint.
 * Values arrive already formatted from the server.
 */
defineProps<{
    label: string;
    value: string;
    hint?: string;
    tone?: 'default' | 'success' | 'notice' | 'muted';
}>();
</script>

<template>
    <div class="flex flex-col gap-1 rounded-[14px] border border-line bg-white p-4">
        <span class="text-[13px] font-medium text-muted">{{ label }}</span>
        <span
            class="font-mono text-2xl font-semibold"
            :class="tone === 'success' ? 'text-success' : tone === 'notice' ? 'text-notice' : tone === 'muted' ? 'text-muted' : 'text-ink'"
        >{{ value }}</span>
        <span
            v-if="hint"
            class="text-[13px] leading-snug text-muted"
        >{{ hint }}</span>
    </div>
</template>
