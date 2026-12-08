<script setup lang="ts">
const model = defineModel<string | null>();
</script>

<template>
    <textarea
        v-model="model"
        class="min-h-20 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30"
    />
</template>
