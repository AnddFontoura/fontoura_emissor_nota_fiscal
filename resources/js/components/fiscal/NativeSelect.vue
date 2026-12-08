<script setup lang="ts">
import type { Option } from '@/types';

defineProps<{
    options: Option<string | number>[];
    placeholder?: string;
}>();

const model = defineModel<string | number | null>();
</script>

<template>
    <select
        v-model="model"
        class="h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30 [&>option]:bg-background"
    >
        <option v-if="placeholder !== undefined" value="">
            {{ placeholder }}
        </option>
        <option v-for="opt in options" :key="opt.value" :value="opt.value">
            {{ opt.label }}
        </option>
    </select>
</template>
