<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Printer, TriangleAlert } from '@lucide/vue';
import { computed, ref } from 'vue';
import Field from '@/components/fiscal/Field.vue';
import PageShell from '@/components/fiscal/PageShell.vue';
import StatusBadge from '@/components/fiscal/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { competenceLabel, money, percent } from '@/lib/format';
import { calculate, index, status as updateStatus } from '@/routes/taxes';

const props = defineProps<{
    competence: string;
    assessment: Record<string, any> | null;
    company: { name: string; cnpj: string; tax_regime: string };
    pendingInvoices: number;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Apuração e guias', href: index() }] },
});

const page = usePage();
const canOperate = computed(() => page.props.tenant?.can.operate);
const a = computed(() => props.assessment);
const statusLabel: Record<string, string> = {
    open: 'Aberta',
    closed: 'Fechada',
    paid: 'Paga',
};

const calcForm = useForm({
    competence: props.competence,
    rbt12_override:
        a.value?.rbt12_override_cents != null
            ? a.value.rbt12_override_cents / 100
            : '',
    payroll12:
        a.value?.payroll12_cents != null ? a.value.payroll12_cents / 100 : '',
});
const payment = ref('');

function recalc() {
    calcForm
        .transform((d) => ({
            ...d,
            rbt12_override: d.rbt12_override === '' ? null : d.rbt12_override,
            payroll12: d.payroll12 === '' ? null : d.payroll12,
        }))
        .post(calculate().url, { preserveScroll: true });
}
function printPage() {
    window.print();
}
function setStatus(status: string) {
    router.put(
        updateStatus(a.value!.id).url,
        { status, payment_reference: payment.value || null },
        { preserveScroll: true },
    );
}
</script>

<template>
    <Head :title="`Apuração ${competenceLabel(competence)}`" />
    <PageShell
        :title="`Apuração ${competenceLabel(competence)}`"
        :description="`${company.name} · ${company.tax_regime}`"
    >
        <template #actions>
            <StatusBadge
                v-if="a"
                :status="a.status"
                :label="statusLabel[a.status]"
            />
            <Button v-if="a" variant="outline" @click="printPage"
                ><Printer class="size-4" /> Imprimir</Button
            >
        </template>

        <div
            v-if="pendingInvoices"
            class="flex gap-2 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-200"
        >
            <TriangleAlert class="size-4 shrink-0" />
            {{ pendingInvoices }} nota(s) desta competência ainda não estão
            autorizadas e não entram na base. Emita-as e recalcule.
        </div>

        <div v-if="a" class="grid gap-4 lg:grid-cols-3 print:block">
            <div class="rounded-xl border bg-card p-4 lg:col-span-2">
                <h2 class="mb-3 text-sm font-semibold">
                    Da arrecadação à base de cálculo
                </h2>
                <dl class="grid gap-2 text-sm tabular-nums">
                    <div class="flex justify-between">
                        <dt class="text-muted-foreground">
                            Total movimentado pela plataforma (vagas + taxas)
                        </dt>
                        <dd>{{ money(a.gross_collected_cents) }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-muted-foreground">
                            (−) Valores repassados aos times
                        </dt>
                        <dd>
                            {{
                                money(
                                    a.gross_collected_cents -
                                        a.platform_revenue_cents,
                                )
                            }}
                        </dd>
                    </div>
                    <div class="flex justify-between border-t pt-2">
                        <dt>Receita própria (taxas da plataforma)</dt>
                        <dd>{{ money(a.platform_revenue_cents) }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-muted-foreground">
                            Lucro líquido após custo bancário (informativo)
                        </dt>
                        <dd>{{ money(a.net_profit_cents) }}</dd>
                    </div>
                    <div
                        class="flex justify-between border-t pt-2 font-semibold"
                    >
                        <dt>
                            Base de cálculo — {{ a.invoice_count }} NFS-e
                            autorizada(s)
                        </dt>
                        <dd>{{ money(a.tax_base_cents) }}</dd>
                    </div>
                </dl>

                <h2 class="mt-6 mb-3 text-sm font-semibold">Tributos</h2>
                <table class="w-full text-sm tabular-nums">
                    <thead class="text-left text-xs text-muted-foreground">
                        <tr>
                            <th class="py-1 font-medium">Tributo</th>
                            <th class="py-1 text-right font-medium">
                                Alíquota s/ base
                            </th>
                            <th class="py-1 text-right font-medium">Valor</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in a.breakdown"
                            :key="row.tax"
                            class="border-t"
                        >
                            <td class="py-1.5">{{ row.label }}</td>
                            <td class="py-1.5 text-right">
                                {{
                                    row.rate != null
                                        ? percent(row.rate, 2)
                                        : '—'
                                }}
                            </td>
                            <td class="py-1.5 text-right">
                                {{ money(row.cents) }}
                            </td>
                        </tr>
                        <tr class="border-t font-semibold">
                            <td class="py-2">Total estimado</td>
                            <td class="py-2 text-right">
                                {{ percent(a.effective_rate) }}
                            </td>
                            <td class="py-2 text-right">
                                {{ money(a.tax_amount_cents) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
                <ul
                    class="mt-4 list-disc space-y-1 pl-5 text-xs text-muted-foreground"
                >
                    <li v-for="(n, i) in a.notes" :key="i">{{ n }}</li>
                </ul>
            </div>

            <div class="space-y-4 print:hidden">
                <div class="rounded-xl border bg-card p-4 text-sm">
                    <dl class="grid gap-2">
                        <div v-if="a.annex">
                            <dt class="text-xs text-muted-foreground">
                                Simples Nacional
                            </dt>
                            <dd>
                                Anexo {{ a.annex }} · faixa {{ a.bracket }} ·
                                nominal {{ percent(a.nominal_rate) }}
                            </dd>
                        </div>
                        <div v-if="a.rbt12_cents != null">
                            <dt class="text-xs text-muted-foreground">
                                RBT12 considerada
                            </dt>
                            <dd class="tabular-nums">
                                {{ money(a.rbt12_cents) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Vencimento
                            </dt>
                            <dd>{{ a.due_date ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Calculada em
                            </dt>
                            <dd>{{ a.calculated_at }}</dd>
                        </div>
                        <div v-if="a.paid_at">
                            <dt class="text-xs text-muted-foreground">
                                Paga em
                            </dt>
                            <dd>{{ a.paid_at }} · {{ a.payment_reference }}</dd>
                        </div>
                    </dl>
                </div>

                <div
                    v-if="canOperate"
                    class="space-y-2 rounded-xl border bg-card p-4"
                >
                    <template v-if="a.status === 'open'">
                        <Button
                            class="w-full"
                            variant="outline"
                            @click="setStatus('closed')"
                            >Fechar apuração</Button
                        >
                    </template>
                    <template v-else-if="a.status === 'closed'">
                        <Field label="Nº do DAS/DARF pago"
                            ><Input v-model="payment"
                        /></Field>
                        <Button
                            class="w-full"
                            :disabled="!payment"
                            @click="setStatus('paid')"
                            >Marcar como paga</Button
                        >
                        <Button
                            class="w-full"
                            variant="ghost"
                            @click="setStatus('open')"
                            >Reabrir</Button
                        >
                    </template>
                </div>
            </div>
        </div>

        <form
            v-if="canOperate && (!a || a.status === 'open')"
            class="grid max-w-3xl gap-3 rounded-xl border bg-card p-4 sm:grid-cols-3 sm:items-end print:hidden"
            @submit.prevent="recalc"
        >
            <Field
                label="RBT12 manual (R$)"
                :error="calcForm.errors.rbt12_override"
                hint="Receita dos 12 meses anteriores, se havia faturamento fora do sistema"
            >
                <Input
                    v-model="calcForm.rbt12_override"
                    type="number"
                    step="0.01"
                    min="0"
                />
            </Field>
            <Field
                label="Folha 12 meses (R$)"
                :error="calcForm.errors.payroll12"
                hint="Para o Fator R (Simples)"
                ><Input
                    v-model="calcForm.payroll12"
                    type="number"
                    step="0.01"
                    min="0"
            /></Field>
            <Button type="submit" :disabled="calcForm.processing">{{
                a ? 'Recalcular' : 'Calcular'
            }}</Button>
        </form>
    </PageShell>
</template>
