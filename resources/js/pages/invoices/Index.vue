<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';
import NativeSelect from '@/components/fiscal/NativeSelect.vue';
import PageShell from '@/components/fiscal/PageShell.vue';
import Pagination from '@/components/fiscal/Pagination.vue';
import StatusBadge from '@/components/fiscal/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { money } from '@/lib/format';
import { index, issueAll, show, xmlExport } from '@/routes/invoices';
import type { Option, Paginated } from '@/types';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Notas fiscais', href: index() }] },
});

type Invoice = {
    id: number;
    uuid: string;
    status: string;
    status_label: string;
    competence: string;
    taker_name: string;
    taker_document: string | null;
    amount: number;
    nfse_number: string | null;
    issued_at: string | null;
    entries_count: number;
    needs_cancellation: boolean;
    last_message: string | null;
};

const props = defineProps<{
    invoices: Paginated<Invoice>;
    counts: Record<string, { count: number; amount: number }>;
    filters: Record<string, string | undefined>;
    statuses: Option[];
}>();

const page = usePage();
const canOperate = computed(() => page.props.tenant?.can.operate);
const f = reactive({
    status: props.filters.status ?? '',
    competence: props.filters.competence ?? '',
    search: props.filters.search ?? '',
});

function apply() {
    router.get(
        index().url,
        Object.fromEntries(Object.entries(f).filter(([, v]) => v !== '')),
        { preserveState: true },
    );
}
const drafts = computed(() => props.counts.draft?.count ?? 0);
function issueDrafts() {
    if (confirm(`Enviar ${drafts.value} nota(s) em rascunho para emissão?`))
        router.post(issueAll().url, { competence: f.competence || undefined });
}
const failed = computed(
    () =>
        (props.counts.rejected?.count ?? 0) + (props.counts.error?.count ?? 0),
);
function retryFailed() {
    if (
        confirm(
            `Reenviar ${failed.value} nota(s) rejeitada(s) ou com erro${f.competence ? ` da competência ${f.competence}` : ''}?`,
        )
    )
        router.post(issueAll().url, {
            competence: f.competence || undefined,
            failed: true,
        });
}

// ZIP com os XMLs do mês para a contabilidade: usa a competência do filtro ou,
// sem filtro, o mês anterior (o que normalmente se fecha com o contador).
const exportCompetence = computed(() => {
    if (f.competence) {
        return f.competence;
    }
    const d = new Date();
    d.setDate(1);
    d.setMonth(d.getMonth() - 1);

    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
});
const exportLabel = computed(() => {
    const [y, m] = exportCompetence.value.split('-');

    return `${m}/${y}`;
});
</script>

<template>
    <Head title="Notas fiscais" />
    <PageShell
        title="Notas fiscais (NFS-e)"
        description="Rascunhos são gerados a partir das receitas; a emissão roda em fila, com nova tentativa automática em falhas de comunicação."
    >
        <template #actions>
            <Button as-child variant="outline">
                <a
                    :href="xmlExport(exportCompetence).url"
                    title="ZIP com os XMLs das notas autorizadas e canceladas + resumo.csv, para a contabilidade"
                    >Baixar XMLs de {{ exportLabel }}</a
                >
            </Button>
            <Button
                v-if="canOperate && failed"
                variant="outline"
                @click="retryFailed"
                >Reenviar {{ failed }} com falha</Button
            >
            <Button v-if="canOperate && drafts" @click="issueDrafts"
                >Emitir {{ drafts }} rascunho(s)</Button
            >
        </template>

        <div class="flex flex-wrap gap-2 text-sm">
            <button
                v-for="s in statuses"
                :key="s.value"
                class="rounded-full border px-3 py-1"
                :class="
                    f.status === s.value
                        ? 'bg-primary text-primary-foreground'
                        : 'hover:bg-accent'
                "
                @click="
                    f.status = f.status === s.value ? '' : s.value;
                    apply();
                "
            >
                {{ s.label }}
                <span class="tabular-nums opacity-70">{{
                    counts[s.value]?.count ?? 0
                }}</span>
            </button>
        </div>

        <form class="flex flex-wrap gap-2" @submit.prevent="apply">
            <Input v-model="f.competence" type="month" class="w-40" />
            <Input
                v-model="f.search"
                placeholder="Tomador, CPF ou nº da nota"
                class="w-64"
            />
            <NativeSelect
                v-model="f.status"
                :options="statuses"
                placeholder="Todos os status"
                class="w-44"
            />
            <Button type="submit" variant="secondary">Filtrar</Button>
        </form>

        <div class="overflow-x-auto rounded-xl border">
            <table class="w-full text-sm">
                <thead
                    class="bg-muted/50 text-left text-xs text-muted-foreground"
                >
                    <tr>
                        <th class="px-3 py-2 font-medium">Nº NFS-e</th>
                        <th class="px-3 py-2 font-medium">Competência</th>
                        <th class="px-3 py-2 font-medium">Tomador</th>
                        <th class="px-3 py-2 text-right font-medium">Valor</th>
                        <th class="px-3 py-2 font-medium">Situação</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="i in invoices.data"
                        :key="i.id"
                        class="cursor-pointer border-t hover:bg-muted/30"
                        @click="router.visit(show(i.uuid).url)"
                    >
                        <td class="px-3 py-2 tabular-nums">
                            <Link
                                :href="show(i.uuid)"
                                class="font-medium underline-offset-4 hover:underline"
                                >{{ i.nfse_number ?? '—' }}</Link
                            >
                        </td>
                        <td class="px-3 py-2">{{ i.competence }}</td>
                        <td class="px-3 py-2">
                            <p>{{ i.taker_name }}</p>
                            <p class="text-xs text-muted-foreground">
                                {{ i.taker_document ?? '' }} ·
                                {{ i.entries_count }} receita(s)
                            </p>
                        </td>
                        <td
                            class="px-3 py-2 text-right font-medium tabular-nums"
                        >
                            {{ money(i.amount) }}
                        </td>
                        <td class="px-3 py-2">
                            <StatusBadge
                                :status="i.status"
                                :label="i.status_label"
                            />
                            <StatusBadge
                                v-if="i.needs_cancellation"
                                status="error"
                                label="Receita estornada"
                                class="ml-1"
                            />
                            <p
                                v-if="
                                    i.last_message &&
                                    ['rejected', 'error'].includes(i.status)
                                "
                                class="mt-0.5 max-w-md truncate text-xs text-red-600"
                                :title="i.last_message"
                            >
                                {{ i.last_message }}
                            </p>
                        </td>
                    </tr>
                    <tr v-if="!invoices.data.length">
                        <td
                            colspan="5"
                            class="px-3 py-8 text-center text-muted-foreground"
                        >
                            Nenhuma nota.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <Pagination :page="invoices" />
    </PageShell>
</template>
