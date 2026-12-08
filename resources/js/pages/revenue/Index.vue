<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import NativeSelect from '@/components/fiscal/NativeSelect.vue';
import PageShell from '@/components/fiscal/PageShell.vue';
import Pagination from '@/components/fiscal/Pagination.vue';
import StatusBadge from '@/components/fiscal/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { money } from '@/lib/format';
import { show as showInvoice } from '@/routes/invoices';
import { generate, index } from '@/routes/revenue';
import type { Option, Paginated } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Receitas da plataforma', href: index() }],
    },
});

type Entry = {
    id: number;
    external_id: string;
    type: string;
    occurred_at: string;
    competence: string;
    payer_name: string | null;
    payer_document: string | null;
    gross: number;
    platform: number;
    bank: number;
    net: number;
    taxable: number;
    status: string;
    status_label: string;
    status_reason: string | null;
    invoice: { uuid: string; number: string | null; status: string } | null;
};

const props = defineProps<{
    entries: Paginated<Entry>;
    totals: {
        count: number;
        gross: number;
        platform: number;
        bank: number;
        net: number;
        taxable: number;
    };
    filters: Record<string, string | undefined>;
    sources: { id: number; name: string }[];
    types: Record<string, string>;
    statuses: Option[];
}>();

const page = usePage();
const canOperate = computed(() => page.props.tenant?.can.operate);

const f = reactive({
    competence: props.filters.competence ?? '',
    status: props.filters.status ?? '',
    type: props.filters.type ?? '',
    source: props.filters.source ?? '',
    search: props.filters.search ?? '',
});
const typeOptions = computed(() =>
    Object.entries(props.types).map(([value, label]) => ({ value, label })),
);
const sourceOptions = computed(() =>
    props.sources.map((s) => ({ value: String(s.id), label: s.name })),
);

function apply() {
    const query = Object.fromEntries(
        Object.entries(f).filter(([, v]) => v !== ''),
    );
    router.get(index().url, query, {
        preserveState: true,
        preserveScroll: true,
    });
}

const selected = ref<number[]>([]);
const pendingOnPage = computed(() =>
    props.entries.data.filter((e) => e.status === 'pending').map((e) => e.id),
);
function toggleAll(ev: Event) {
    selected.value = (ev.target as HTMLInputElement).checked
        ? [...pendingOnPage.value]
        : [];
}

function generateSelected() {
    router.post(generate().url, { entry_ids: selected.value });
}
function generateClosedMonths() {
    router.post(generate().url, {
        competence: f.competence || undefined,
        source: f.source || undefined,
    });
}
</script>

<template>
    <Head title="Receitas" />
    <PageShell
        title="Receitas da plataforma"
        description="Cada linha é uma receita do Sisbrasfute. Só a coluna “Base da nota” (taxa paga à plataforma) vira valor de NFS-e; o total movimentado inclui dinheiro dos times e aparece só para conferência."
    >
        <template #actions>
            <template v-if="canOperate">
                <Button v-if="selected.length" @click="generateSelected"
                    >Gerar notas das {{ selected.length }} selecionadas</Button
                >
                <Button variant="outline" @click="generateClosedMonths"
                    >Gerar notas dos meses fechados</Button
                >
            </template>
        </template>

        <form class="flex flex-wrap items-end gap-2" @submit.prevent="apply">
            <Input v-model="f.competence" type="month" class="w-40" />
            <NativeSelect
                v-model="f.status"
                :options="statuses"
                placeholder="Todos os status"
                class="w-40"
            />
            <NativeSelect
                v-model="f.type"
                :options="typeOptions"
                placeholder="Todos os tipos"
                class="w-56"
            />
            <NativeSelect
                v-if="sources.length > 1"
                v-model="f.source"
                :options="sourceOptions"
                placeholder="Todas as origens"
                class="w-48"
            />
            <Input
                v-model="f.search"
                placeholder="Pagador ou CPF"
                class="w-48"
            />
            <Button type="submit" variant="secondary">Filtrar</Button>
        </form>

        <div class="grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded-lg border p-3">
                <p class="text-xs text-muted-foreground">Total movimentado</p>
                <p class="font-semibold tabular-nums">
                    {{ money(totals.gross) }}
                </p>
            </div>
            <div class="rounded-lg border p-3">
                <p class="text-xs text-muted-foreground">Taxas da plataforma</p>
                <p class="font-semibold tabular-nums">
                    {{ money(totals.platform) }}
                </p>
            </div>
            <div class="rounded-lg border p-3">
                <p class="text-xs text-muted-foreground">Custo bancário</p>
                <p class="font-semibold tabular-nums">
                    {{ money(totals.bank) }}
                </p>
            </div>
            <div class="rounded-lg border p-3">
                <p class="text-xs text-muted-foreground">
                    Base das notas ({{ totals.count }} lanç.)
                </p>
                <p class="font-semibold tabular-nums">
                    {{ money(totals.taxable) }}
                </p>
            </div>
        </div>

        <div class="overflow-x-auto rounded-xl border">
            <table class="w-full text-sm">
                <thead
                    class="bg-muted/50 text-left text-xs text-muted-foreground"
                >
                    <tr>
                        <th class="px-3 py-2">
                            <input
                                v-if="canOperate && pendingOnPage.length"
                                type="checkbox"
                                class="size-4"
                                @change="toggleAll"
                            />
                        </th>
                        <th class="px-3 py-2 font-medium">Data</th>
                        <th class="px-3 py-2 font-medium">Tipo</th>
                        <th class="px-3 py-2 font-medium">Pagador</th>
                        <th class="px-3 py-2 text-right font-medium">
                            Movimentado
                        </th>
                        <th class="px-3 py-2 text-right font-medium">
                            Taxa plataforma
                        </th>
                        <th class="px-3 py-2 text-right font-medium">Lucro</th>
                        <th class="px-3 py-2 text-right font-medium">
                            Base da nota
                        </th>
                        <th class="px-3 py-2 font-medium">Situação</th>
                    </tr>
                </thead>
                <tbody class="tabular-nums">
                    <tr v-for="e in entries.data" :key="e.id" class="border-t">
                        <td class="px-3 py-2">
                            <input
                                v-if="canOperate && e.status === 'pending'"
                                v-model="selected"
                                type="checkbox"
                                :value="e.id"
                                class="size-4"
                            />
                        </td>
                        <td class="px-3 py-2 whitespace-nowrap">
                            {{ e.occurred_at }}
                        </td>
                        <td class="px-3 py-2">{{ types[e.type] ?? e.type }}</td>
                        <td class="px-3 py-2">
                            <p>{{ e.payer_name ?? '—' }}</p>
                            <p class="text-xs text-muted-foreground">
                                {{ e.payer_document ?? 'sem documento' }}
                            </p>
                        </td>
                        <td class="px-3 py-2 text-right text-muted-foreground">
                            {{ money(e.gross) }}
                        </td>
                        <td class="px-3 py-2 text-right">
                            {{ money(e.platform) }}
                        </td>
                        <td class="px-3 py-2 text-right">{{ money(e.net) }}</td>
                        <td class="px-3 py-2 text-right font-medium">
                            {{ money(e.taxable) }}
                        </td>
                        <td class="px-3 py-2">
                            <StatusBadge
                                :status="e.status"
                                :label="e.status_label"
                            />
                            <p
                                v-if="e.status_reason"
                                class="mt-0.5 text-xs text-muted-foreground"
                            >
                                {{ e.status_reason }}
                            </p>
                            <Link
                                v-if="e.invoice"
                                :href="showInvoice(e.invoice.uuid)"
                                class="mt-0.5 block text-xs underline underline-offset-4"
                            >
                                Nota {{ e.invoice.number ?? '' }} ({{
                                    e.invoice.status
                                }})
                            </Link>
                        </td>
                    </tr>
                    <tr v-if="!entries.data.length">
                        <td
                            colspan="9"
                            class="px-3 py-8 text-center text-muted-foreground"
                        >
                            Nenhuma receita encontrada.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <Pagination :page="entries" />
    </PageShell>
</template>
