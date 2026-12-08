<script setup lang="ts">
defineProps<{
    label: string;
    value: string;
    hint?: string;
    tone?: 'default' | 'warn' | 'danger' | 'good';
}>();
</script>

<template>
    <div class="rounded-xl border bg-card p-4">
        <p
            class="text-xs font-medium tracking-wide text-muted-foreground uppercase"
        >
            {{ label }}
        </p>
        <p
            class="mt-1 text-2xl font-semibold tabular-nums"
            :class="{
                'text-amber-600 dark:text-amber-400': tone === 'warn',
                'text-red-600 dark:text-red-400': tone === 'danger',
                'text-emerald-600 dark:text-emerald-400': tone === 'good',
            }"
        >
            {{ value }}
        </p>
        <p v-if="hint" class="mt-1 text-xs text-muted-foreground">{{ hint }}</p>
    </div>
</template>
