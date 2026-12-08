<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import PageShell from '@/components/fiscal/PageShell.vue';
import StatusBadge from '@/components/fiscal/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { money, percent, previousMonth } from '@/lib/format';
import { calculate, index, show } from '@/routes/taxes';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Apuração e guias', href: index() }] },
});

defineProps<{ assessments: Record<string, any>[] }>();

const page = usePage();
const canOperate = computed(() => page.props.tenant?.can.operate);
const competence = ref(previousMonth());
const statusLabel: Record<string, string> = {
    open: 'Aberta',
    closed: 'Fechada',
    paid: 'Paga',
};
</script>

<template>
    <Head title="Apuração e guias" />
    <PageShell
        title="Apuração e guias"
        description="Tributos calculados sobre a receita própria da plataforma (notas autorizadas + receita ainda sem nota), nunca sobre o total arrecadado dos jogadores."
    >
        <template #actions>
            <form
                v-if="canOperate"
                class="flex gap-2"
                @submit.prevent="router.post(calculate().url, { competence })"
            >
                <Input
                    v-model="competence"
                    type="month"
                    class="w-40"
                    required
                />
                <Button type="submit">Calcular competência</Button>
            </form>
        </template>

        <div class="overflow-x-auto rounded-xl border">
            <table class="w-full text-sm">
                <thead
                    class="bg-muted/50 text-left text-xs text-muted-foreground"
                >
                    <tr>
                        <th class="px-3 py-2 font-medium">Competência</th>
                        <th class="px-3 py-2 text-right font-medium">
                            Total movimentado
                        </th>
                        <th class="px-3 py-2 text-right font-medium">
                            Base (receita própria)
                        </th>
                        <th class="px-3 py-2 text-right font-medium">
                            Alíquota efetiva
                        </th>
                        <th class="px-3 py-2 text-right font-medium">
                            Tributos
                        </th>
                        <th class="px-3 py-2 font-medium">Vencimento</th>
                        <th class="px-3 py-2 font-medium">Situação</th>
                    </tr>
                </thead>
                <tbody class="tabular-nums">
                    <tr v-for="a in assessments" :key="a.id" class="border-t">
                        <td class="px-3 py-2">
                            <Link
                                :href="show(a.competence_key)"
                                class="font-medium underline underline-offset-4"
                                >{{ a.competence_label }}</Link
                            >
                        </td>
                        <td class="px-3 py-2 text-right text-muted-foreground">
                            {{ money(a.gross_collected_cents) }}
                        </td>
                        <td class="px-3 py-2 text-right">
                            {{ money(a.tax_base_cents) }}
                        </td>
                        <td class="px-3 py-2 text-right">
                            {{ percent(a.effective_rate) }}
                        </td>
                        <td class="px-3 py-2 text-right font-semibold">
                            {{ money(a.tax_amount_cents) }}
                        </td>
                        <td class="px-3 py-2">{{ a.due_date ?? '—' }}</td>
                        <td class="px-3 py-2">
                            <StatusBadge
                                :status="a.status"
                                :label="statusLabel[a.status] ?? a.status"
                            />
                        </td>
                    </tr>
                    <tr v-if="!assessments.length">
                        <td
                            colspan="7"
                            class="px-3 py-8 text-center text-muted-foreground"
                        >
                            Nenhuma apuração. Escolha a competência e clique em
                            calcular.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </PageShell>
</template>
