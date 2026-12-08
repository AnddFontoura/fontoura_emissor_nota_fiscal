<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { Paginated } from '@/types';

defineProps<{ page: Paginated<unknown> }>();
</script>

<template>
    <div
        v-if="page.last_page > 1"
        class="flex flex-wrap items-center justify-between gap-2 text-sm"
    >
        <span class="text-muted-foreground"
            >{{ page.from }}–{{ page.to }} de {{ page.total }}</span
        >
        <div class="flex flex-wrap gap-1">
            <template v-for="(link, i) in page.links" :key="i">
                <Link
                    v-if="link.url"
                    :href="link.url"
                    preserve-scroll
                    class="rounded-md border px-2.5 py-1"
                    :class="
                        link.active
                            ? 'bg-primary text-primary-foreground'
                            : 'hover:bg-accent'
                    "
                    ><span v-html="link.label"
                /></Link>
                <span
                    v-else
                    class="rounded-md border px-2.5 py-1 opacity-40"
                    v-html="link.label"
                />
            </template>
        </div>
    </div>
</template>
