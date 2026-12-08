<script setup lang="ts">
import { computed, ref } from 'vue';
import { money } from '@/lib/format';

/** Série única: receita da plataforma por competência (base das notas). */
const props = defineProps<{
    months: {
        competence: string;
        gross: number;
        platform: number;
        net: number;
    }[];
}>();

const hovered = ref<number | null>(null);
const max = computed(() => Math.max(1, ...props.months.map((m) => m.platform)));
const height = (v: number) => `${Math.max(0, (v / max.value) * 100)}%`;
</script>

<template>
    <div class="viz-root">
        <div
            v-if="months.length === 0"
            class="py-10 text-center text-sm text-muted-foreground"
        >
            Nenhuma receita importada ainda.
        </div>
        <div
            v-else
            class="relative flex h-48 items-end gap-3 border-b border-border/70 pb-px"
            role="img"
            aria-label="Receita da plataforma por mês"
        >
            <div
                v-for="(m, i) in months"
                :key="m.competence"
                class="relative flex h-full flex-1 items-end justify-center"
                @mouseenter="hovered = i"
                @mouseleave="hovered = null"
                @focusin="hovered = i"
                @focusout="hovered = null"
                tabindex="0"
            >
                <div
                    class="viz-bar w-full max-w-12 rounded-t-[4px] transition-opacity"
                    :class="{ 'opacity-60': hovered !== null && hovered !== i }"
                    :style="{ height: height(m.platform) }"
                />
                <span
                    v-if="i === months.length - 1"
                    class="absolute text-xs font-medium text-foreground tabular-nums"
                    :style="{ bottom: `calc(${height(m.platform)} + 4px)` }"
                >
                    {{ money(m.platform) }}
                </span>
                <div
                    v-if="hovered === i"
                    class="pointer-events-none absolute bottom-full z-10 mb-2 w-52 rounded-md border bg-popover p-2 text-xs text-popover-foreground shadow-md"
                >
                    <p class="mb-1 font-semibold">{{ m.competence }}</p>
                    <p class="flex justify-between">
                        <span class="text-muted-foreground"
                            >Receita da plataforma</span
                        ><span class="tabular-nums">{{
                            money(m.platform)
                        }}</span>
                    </p>
                    <p class="flex justify-between">
                        <span class="text-muted-foreground">Lucro líquido</span
                        ><span class="tabular-nums">{{ money(m.net) }}</span>
                    </p>
                    <p class="flex justify-between">
                        <span class="text-muted-foreground"
                            >Total movimentado</span
                        ><span class="tabular-nums">{{ money(m.gross) }}</span>
                    </p>
                </div>
            </div>
        </div>
        <div class="mt-1.5 flex gap-3 text-xs text-muted-foreground">
            <span
                v-for="m in months"
                :key="m.competence"
                class="flex-1 text-center"
                >{{ m.competence }}</span
            >
        </div>
    </div>
</template>

<style scoped>
.viz-root {
    --series-1: #257de0;
}
:global(.dark) .viz-root {
    --series-1: #338ced;
}
.viz-bar {
    background: var(--series-1);
}
</style>
