<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { CircleCheck, CircleDashed } from '@lucide/vue';
import { computed } from 'vue';
import PageShell from '@/components/fiscal/PageShell.vue';
import RevenueChart from '@/components/fiscal/RevenueChart.vue';
import StatCard from '@/components/fiscal/StatCard.vue';
import { money, percent } from '@/lib/format';
import { dashboard } from '@/routes';
import { index as certificates } from '@/routes/certificates';
import { index as invoicesRoute } from '@/routes/invoices';
import { index as revenue } from '@/routes/revenue';
import { index as serviceProfiles } from '@/routes/service-profiles';
import { index as sources } from '@/routes/sources';
import { index as taxes } from '@/routes/taxes';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Painel', href: dashboard() }] },
});

const props = defineProps<{
    months: {
        competence: string;
        gross: number;
        platform: number;
        net: number;
    }[];
    pending: { entries: number; amount: number };
    invoices: {
        authorized: number;
        draft: number;
        in_progress: number;
        failed: number;
        needs_cancellation: number;
    };
    lastAssessment: {
        competence: string;
        tax_amount_cents: number;
        tax_base_cents: number;
        status: string;
        effective_rate: number | null;
    } | null;
    setup: {
        certificate: { subject: string; valid_to: string; days: number } | null;
        has_profile: boolean;
        has_source: boolean;
        environment: string;
        driver: string;
    };
}>();

const steps = computed(() => [
    {
        done: !!props.setup.certificate,
        label: 'Enviar o certificado digital A1',
        href: certificates(),
    },
    {
        done: props.setup.has_profile,
        label: 'Cadastrar um perfil de serviço (código de tributação e ISS)',
        href: serviceProfiles(),
    },
    {
        done: props.setup.has_source,
        label: 'Conectar a origem de receita (Sisbrasfute)',
        href: sources(),
    },
]);
const setupDone = computed(() => steps.value.every((s) => s.done));
</script>

<template>
    <Head title="Painel" />
    <PageShell
        title="Painel"
        description="Notas emitidas apenas sobre o que foi pago à plataforma. O valor das vagas pertence aos times e não entra na base de cálculo."
    >
        <div v-if="!setupDone" class="rounded-xl border bg-card p-4">
            <h2 class="mb-3 text-sm font-semibold">Primeiros passos</h2>
            <ul class="space-y-2">
                <li
                    v-for="s in steps"
                    :key="s.label"
                    class="flex items-center gap-2 text-sm"
                >
                    <CircleCheck
                        v-if="s.done"
                        class="size-4 text-emerald-600"
                    />
                    <CircleDashed v-else class="size-4 text-muted-foreground" />
                    <Link
                        :href="s.href"
                        :class="
                            s.done
                                ? 'text-muted-foreground line-through'
                                : 'underline underline-offset-4'
                        "
                        >{{ s.label }}</Link
                    >
                </li>
            </ul>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <Link :href="revenue({ query: { status: 'pending' } })">
                <StatCard
                    label="Receitas a faturar"
                    :value="money(pending.amount)"
                    :hint="`${pending.entries} lançamento(s) pendente(s)`"
                />
            </Link>
            <Link :href="invoicesRoute({ query: { status: 'authorized' } })">
                <StatCard
                    label="Notas autorizadas"
                    :value="String(invoices.authorized)"
                    tone="good"
                    :hint="`${invoices.draft} em rascunho · ${invoices.in_progress} em processamento`"
                />
            </Link>
            <Link :href="invoicesRoute({ query: { status: 'error' } })">
                <StatCard
                    label="Com problema"
                    :value="String(invoices.failed)"
                    :tone="invoices.failed ? 'danger' : 'default'"
                    :hint="
                        invoices.needs_cancellation
                            ? `${invoices.needs_cancellation} com receita estornada`
                            : 'Rejeitadas ou com erro'
                    "
                />
            </Link>
            <Link :href="taxes()">
                <StatCard
                    label="Última apuração"
                    :value="
                        lastAssessment
                            ? money(lastAssessment.tax_amount_cents)
                            : '—'
                    "
                    :hint="
                        lastAssessment
                            ? `Base ${money(lastAssessment.tax_base_cents)} · alíquota efetiva ${percent(lastAssessment.effective_rate)}`
                            : 'Nenhuma apuração calculada'
                    "
                />
            </Link>
        </div>

        <div class="rounded-xl border bg-card p-4">
            <div class="mb-4">
                <h2 class="text-sm font-semibold">
                    Receita da plataforma por mês
                </h2>
                <p class="text-xs text-muted-foreground">
                    Taxas pagas à plataforma (base das notas). Passe o mouse
                    para ver lucro e total movimentado.
                </p>
            </div>
            <RevenueChart :months="months" />

            <table v-if="months.length" class="mt-6 w-full text-sm">
                <thead class="text-left text-xs text-muted-foreground">
                    <tr>
                        <th class="py-1 font-medium">Competência</th>
                        <th class="py-1 text-right font-medium">
                            Total movimentado
                        </th>
                        <th class="py-1 text-right font-medium">
                            Receita da plataforma
                        </th>
                        <th class="py-1 text-right font-medium">
                            Lucro líquido
                        </th>
                    </tr>
                </thead>
                <tbody class="tabular-nums">
                    <tr
                        v-for="m in months"
                        :key="m.competence"
                        class="border-t"
                    >
                        <td class="py-1.5">{{ m.competence }}</td>
                        <td class="py-1.5 text-right text-muted-foreground">
                            {{ money(m.gross) }}
                        </td>
                        <td class="py-1.5 text-right font-medium">
                            {{ money(m.platform) }}
                        </td>
                        <td class="py-1.5 text-right">{{ money(m.net) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <p class="text-xs text-muted-foreground">
            Emissor:
            {{ setup.driver === 'fake' ? 'simulação' : 'NFS-e Nacional' }} ·
            Ambiente: {{ setup.environment }}
            <template v-if="setup.certificate">
                · Certificado válido até
                {{ setup.certificate.valid_to }}</template
            >
        </p>
    </PageShell>
</template>
