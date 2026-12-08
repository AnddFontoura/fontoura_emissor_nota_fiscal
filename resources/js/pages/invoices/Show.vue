<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { CircleAlert, CircleCheck, Download, FileText } from '@lucide/vue';
import { computed, ref } from 'vue';
import Field from '@/components/fiscal/Field.vue';
import NativeSelect from '@/components/fiscal/NativeSelect.vue';
import PageShell from '@/components/fiscal/PageShell.vue';
import StatusBadge from '@/components/fiscal/StatusBadge.vue';
import TextArea from '@/components/fiscal/TextArea.vue';
import { Button } from '@/components/ui/button';
import { money, percent } from '@/lib/format';
import { cancel, danfse, destroy, index, issue, xml } from '@/routes/invoices';

type Invoice = Record<string, any>;

const props = defineProps<{
    invoice: Invoice;
    entries: {
        id: number;
        external_id: string;
        type: string;
        occurred_at: string;
        platform: number;
        bank: number;
        net: number;
        taxable: number;
        status: string;
    }[];
    events: {
        id: number;
        type: string;
        success: boolean;
        message: string | null;
        http_status: number | null;
        user: string | null;
        created_at: string;
    }[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Notas fiscais', href: index() }] },
});

const page = usePage();
const canOperate = computed(() => page.props.tenant?.can.operate);
const showCancel = ref(false);
const cancelForm = useForm({ reason_code: '1', reason: '' });
const reasons = [
    { value: '1', label: 'Erro na emissão' },
    { value: '2', label: 'Serviço não prestado' },
    { value: '9', label: 'Outros' },
];

const inProgress = computed(() =>
    ['queued', 'processing'].includes(props.invoice.status),
);
function reload() {
    router.reload({ only: ['invoice', 'events'] });
}
function doIssue() {
    router.post(issue(props.invoice.uuid).url, {}, { preserveScroll: true });
}
function doCancel() {
    cancelForm.post(cancel(props.invoice.uuid).url, {
        preserveScroll: true,
        onSuccess: () => (showCancel.value = false),
    });
}
function discard() {
    if (confirm('Descartar esta nota? As receitas voltam para pendentes.'))
        router.delete(destroy(props.invoice.uuid).url);
}
</script>

<template>
    <Head :title="`Nota ${invoice.nfse_number ?? 'rascunho'}`" />
    <PageShell
        :title="
            invoice.nfse_number
                ? `NFS-e nº ${invoice.nfse_number}`
                : 'Nota em rascunho'
        "
        :description="`Competência ${invoice.competence} · ${invoice.environment}`"
    >
        <template #actions>
            <StatusBadge
                :status="invoice.status"
                :label="invoice.status_label"
                class="text-sm"
            />
            <Button v-if="inProgress" variant="outline" @click="reload"
                >Atualizar</Button
            >
            <template v-if="canOperate">
                <Button v-if="invoice.can_retry" @click="doIssue">{{
                    invoice.status === 'draft' ? 'Emitir' : 'Tentar novamente'
                }}</Button>
                <Button
                    v-if="invoice.can_cancel"
                    variant="destructive"
                    @click="showCancel = !showCancel"
                    >Cancelar NFS-e</Button
                >
                <Button
                    v-if="invoice.can_discard"
                    variant="ghost"
                    @click="discard"
                    >Descartar</Button
                >
            </template>
        </template>

        <div
            v-if="invoice.needs_cancellation"
            class="flex gap-2 rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-800 dark:border-red-800 dark:bg-red-950/40 dark:text-red-200"
        >
            <CircleAlert class="size-4 shrink-0" />
            Uma ou mais receitas desta nota foram estornadas no Sisbrasfute.
            Avalie cancelar a nota; as receitas não estornadas voltam para
            pendentes e podem ser faturadas de novo.
        </div>

        <form
            v-if="showCancel"
            class="grid gap-3 rounded-xl border border-red-300 p-4 sm:grid-cols-3"
            @submit.prevent="doCancel"
        >
            <Field label="Motivo" :error="cancelForm.errors.reason_code"
                ><NativeSelect
                    v-model="cancelForm.reason_code"
                    :options="reasons"
            /></Field>
            <Field
                class="sm:col-span-2"
                label="Justificativa (mín. 15 caracteres)"
                :error="cancelForm.errors.reason"
                ><TextArea v-model="cancelForm.reason"
            /></Field>
            <div class="sm:col-span-3">
                <Button
                    type="submit"
                    variant="destructive"
                    :disabled="cancelForm.processing"
                    >Confirmar cancelamento</Button
                >
            </div>
        </form>

        <div
            v-if="
                invoice.messages?.length &&
                ['rejected', 'error'].includes(invoice.status)
            "
            class="rounded-lg border border-red-300 p-3 text-sm"
        >
            <p class="mb-1 font-medium text-red-700 dark:text-red-300">
                Retorno da Sefin
            </p>
            <ul class="list-disc space-y-0.5 pl-5">
                <li v-for="(m, i) in invoice.messages" :key="i">
                    <span v-if="m.code" class="font-mono text-xs"
                        >[{{ m.code }}]</span
                    >
                    {{ m.message }}
                </li>
            </ul>
        </div>

        <div class="grid gap-4 lg:grid-cols-3">
            <div class="rounded-xl border bg-card p-4 lg:col-span-2">
                <h2 class="mb-3 text-sm font-semibold">Serviço</h2>
                <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-xs text-muted-foreground">Tomador</dt>
                        <dd>{{ invoice.taker_name }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">CPF/CNPJ</dt>
                        <dd class="tabular-nums">
                            {{ invoice.taker_document ?? 'não identificado' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Valor do serviço
                        </dt>
                        <dd class="text-lg font-semibold tabular-nums">
                            {{ money(invoice.amount) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">ISS</dt>
                        <dd class="tabular-nums">
                            {{ percent(Number(invoice.iss_rate)) }} ·
                            {{ money(invoice.iss_amount)
                            }}{{ invoice.iss_withheld ? ' (retido)' : '' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            cTribNac / cTribMun / NBS
                        </dt>
                        <dd>
                            {{ invoice.national_tax_code }} /
                            {{ invoice.municipal_tax_code ?? '—' }} /
                            {{ invoice.nbs_code ?? '—' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">Perfil</dt>
                        <dd>{{ invoice.service_profile ?? '—' }}</dd>
                    </div>
                    <div class="sm:col-span-2">
                        <dt class="text-xs text-muted-foreground">Descrição</dt>
                        <dd>{{ invoice.description }}</dd>
                    </div>
                </dl>
            </div>
            <div class="rounded-xl border bg-card p-4">
                <h2 class="mb-3 text-sm font-semibold">Documento</h2>
                <dl class="grid gap-2 text-sm">
                    <div>
                        <dt class="text-xs text-muted-foreground">DPS</dt>
                        <dd class="tabular-nums">
                            Série {{ invoice.dps_series ?? '—' }} · nº
                            {{ invoice.dps_number ?? '—' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Chave de acesso
                        </dt>
                        <dd class="font-mono text-xs break-all">
                            {{ invoice.access_key ?? '—' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Emitida em
                        </dt>
                        <dd>{{ invoice.issued_at ?? '—' }}</dd>
                    </div>
                    <div v-if="invoice.cancelled_at">
                        <dt class="text-xs text-muted-foreground">
                            Cancelada em
                        </dt>
                        <dd>
                            {{ invoice.cancelled_at }} —
                            {{ invoice.cancel_reason }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Tentativas
                        </dt>
                        <dd>{{ invoice.attempts }}</dd>
                    </div>
                </dl>
                <div class="mt-4 flex flex-wrap gap-2">
                    <Button
                        v-if="invoice.has_nfse_xml"
                        size="sm"
                        variant="outline"
                        as="a"
                        :href="xml({ invoice: invoice.uuid, kind: 'nfse' }).url"
                        ><Download class="size-4" /> XML NFS-e</Button
                    >
                    <Button
                        v-if="invoice.has_dps_xml"
                        size="sm"
                        variant="outline"
                        as="a"
                        :href="xml({ invoice: invoice.uuid, kind: 'dps' }).url"
                        ><Download class="size-4" /> XML DPS</Button
                    >
                    <Button
                        v-if="invoice.access_key"
                        size="sm"
                        variant="outline"
                        as="a"
                        target="_blank"
                        :href="danfse(invoice.uuid).url"
                        ><FileText class="size-4" /> DANFSe</Button
                    >
                </div>
            </div>
        </div>

        <div class="rounded-xl border bg-card p-4">
            <h2 class="mb-3 text-sm font-semibold">
                Receitas incluídas ({{ entries.length }})
            </h2>
            <table class="w-full text-sm">
                <thead class="text-left text-xs text-muted-foreground">
                    <tr>
                        <th class="py-1 font-medium">Data</th>
                        <th class="py-1 font-medium">Tipo</th>
                        <th class="py-1 text-right font-medium">Taxa</th>
                        <th class="py-1 text-right font-medium">
                            Custo bancário
                        </th>
                        <th class="py-1 text-right font-medium">Base</th>
                        <th class="py-1 font-medium">Situação</th>
                    </tr>
                </thead>
                <tbody class="tabular-nums">
                    <tr v-for="e in entries" :key="e.id" class="border-t">
                        <td class="py-1.5">{{ e.occurred_at }}</td>
                        <td class="py-1.5">{{ e.type }}</td>
                        <td class="py-1.5 text-right">
                            {{ money(e.platform) }}
                        </td>
                        <td class="py-1.5 text-right">{{ money(e.bank) }}</td>
                        <td class="py-1.5 text-right font-medium">
                            {{ money(e.taxable) }}
                        </td>
                        <td class="py-1.5">{{ e.status }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="rounded-xl border bg-card p-4">
            <h2 class="mb-3 text-sm font-semibold">Histórico</h2>
            <ol class="space-y-2 text-sm">
                <li v-for="ev in events" :key="ev.id" class="flex gap-2">
                    <CircleCheck
                        v-if="ev.success"
                        class="mt-0.5 size-4 shrink-0 text-emerald-600"
                    />
                    <CircleAlert
                        v-else
                        class="mt-0.5 size-4 shrink-0 text-red-600"
                    />
                    <div>
                        <p>{{ ev.message }}</p>
                        <p class="text-xs text-muted-foreground">
                            {{ ev.created_at }} · {{ ev.type
                            }}<template v-if="ev.http_status">
                                · HTTP {{ ev.http_status }}</template
                            ><template v-if="ev.user">
                                · {{ ev.user }}</template
                            >
                        </p>
                    </div>
                </li>
                <li v-if="!events.length" class="text-muted-foreground">
                    Sem eventos ainda.
                </li>
            </ol>
        </div>
    </PageShell>
</template>
