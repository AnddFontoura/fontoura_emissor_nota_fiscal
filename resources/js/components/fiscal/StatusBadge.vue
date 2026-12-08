<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{ status: string; label: string }>();

const tone = computed(() => {
    switch (props.status) {
        case 'authorized':
        case 'invoiced':
        case 'paid':
            return 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300';
        case 'queued':
        case 'processing':
        case 'pending':
        case 'open':
            return 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300';
        case 'rejected':
        case 'error':
        case 'refunded':
            return 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300';
        case 'closed':
            return 'bg-sky-100 text-sky-800 dark:bg-sky-900/40 dark:text-sky-300';
        default:
            return 'bg-muted text-muted-foreground';
    }
});
</script>

<template>
    <span
        class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap"
        :class="tone"
        >{{ label }}</span
    >
</template>
