<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import Field from '@/components/fiscal/Field.vue';
import NativeSelect from '@/components/fiscal/NativeSelect.vue';
import PageShell from '@/components/fiscal/PageShell.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { index, store, update } from '@/routes/sources';
import type { Option } from '@/types';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Origens de receita', href: index() }] },
});

const props = defineProps<{
    source: Record<string, any> | null;
    drivers: Option[];
    revenueTypes: Record<string, string>;
    valueBases: Option[];
    groupings: Option[];
    documentPolicies: Option[];
}>();

const s = props.source ?? {};
const isEdit = computed(() => !!props.source);
const form = useForm({
    name: s.name ?? 'Sisbrasfute',
    driver: s.driver ?? 'sisbrasfute_db',
    connection: {
        host: s.connection?.host ?? '',
        port: s.connection?.port ?? 3306,
        database: s.connection?.database ?? 'sisbrasfute',
        username: s.connection?.username ?? '',
        password: '',
    },
    revenue_types: (s.revenue_types ?? []) as string[],
    value_basis: s.value_basis ?? 'platform_fee',
    grouping: s.grouping ?? 'monthly_per_payer',
    missing_document_policy: s.missing_document_policy ?? 'skip',
    import_from: s.import_from ?? '',
    auto_import: s.auto_import ?? true,
    auto_issue: s.auto_issue ?? false,
    issue_day: s.issue_day ?? 1,
    active: s.active ?? true,
});

function submit() {
    if (isEdit.value) {
        form.put(update(props.source!.id).url);
    } else {
        form.post(store().url);
    }
}
</script>

<template>
    <Head :title="isEdit ? 'Editar origem' : 'Nova origem'" />
    <PageShell
        :title="isEdit ? 'Editar origem de receita' : 'Nova origem de receita'"
    >
        <form class="grid max-w-4xl gap-8" @submit.prevent="submit">
            <section class="grid gap-4 sm:grid-cols-2">
                <Field label="Nome" :error="form.errors.name"
                    ><Input v-model="form.name" required
                /></Field>
                <Field label="Tipo" :error="form.errors.driver"
                    ><NativeSelect v-model="form.driver" :options="drivers"
                /></Field>
            </section>

            <section class="grid gap-4 sm:grid-cols-4">
                <h2 class="text-sm font-semibold sm:col-span-4">
                    Conexão com o banco do Sisbrasfute
                </h2>
                <p class="-mt-2 text-xs text-muted-foreground sm:col-span-4">
                    Crie um usuário MySQL só com SELECT nas tabelas
                    system_revenue, wallet_transactions, users, team_finances,
                    user_payouts e team_payouts. As credenciais ficam
                    criptografadas.
                </p>
                <Field
                    class="sm:col-span-3"
                    label="Host"
                    :error="form.errors['connection.host']"
                    ><Input v-model="form.connection.host" required
                /></Field>
                <Field label="Porta" :error="form.errors['connection.port']"
                    ><Input
                        v-model="form.connection.port"
                        type="number"
                        required
                /></Field>
                <Field
                    class="sm:col-span-2"
                    label="Banco"
                    :error="form.errors['connection.database']"
                    ><Input v-model="form.connection.database" required
                /></Field>
                <Field
                    label="Usuário"
                    :error="form.errors['connection.username']"
                    ><Input
                        v-model="form.connection.username"
                        required
                        autocomplete="off"
                /></Field>
                <Field
                    label="Senha"
                    :error="form.errors['connection.password']"
                    :hint="isEdit ? 'Em branco = manter a atual' : undefined"
                >
                    <Input
                        v-model="form.connection.password"
                        type="password"
                        autocomplete="new-password"
                        :required="!isEdit"
                    />
                </Field>
            </section>

            <section class="grid gap-4 sm:grid-cols-2">
                <h2 class="text-sm font-semibold sm:col-span-2">
                    Regras da nota
                </h2>
                <Field
                    label="Valor do serviço na nota"
                    :error="form.errors.value_basis"
                    hint="Recomendado: taxa paga à plataforma. Use lucro líquido só com orientação contábil."
                >
                    <NativeSelect
                        v-model="form.value_basis"
                        :options="valueBases"
                    />
                </Field>
                <Field label="Agrupamento" :error="form.errors.grouping"
                    ><NativeSelect v-model="form.grouping" :options="groupings"
                /></Field>
                <Field
                    label="Pagador sem CPF/CNPJ"
                    :error="form.errors.missing_document_policy"
                    ><NativeSelect
                        v-model="form.missing_document_policy"
                        :options="documentPolicies"
                /></Field>
                <Field
                    label="Importar receitas a partir de"
                    :error="form.errors.import_from"
                    ><Input v-model="form.import_from" type="date"
                /></Field>
                <fieldset class="sm:col-span-2">
                    <legend class="mb-2 text-sm font-medium">
                        Tipos de receita
                        <span class="font-normal text-muted-foreground"
                            >(nenhum marcado = todos)</span
                        >
                    </legend>
                    <div class="flex flex-wrap gap-x-5 gap-y-2">
                        <label
                            v-for="(label, key) in revenueTypes"
                            :key="key"
                            class="flex items-center gap-2 text-sm"
                        >
                            <input
                                v-model="form.revenue_types"
                                type="checkbox"
                                :value="key"
                                class="size-4"
                            />
                            {{ label }}
                        </label>
                    </div>
                </fieldset>
            </section>

            <section class="grid gap-4 sm:grid-cols-2">
                <h2 class="text-sm font-semibold sm:col-span-2">Automação</h2>
                <label class="flex items-center gap-2 text-sm"
                    ><input
                        v-model="form.auto_import"
                        type="checkbox"
                        class="size-4"
                    />
                    Importar automaticamente (a cada 15 min)</label
                >
                <label class="flex items-center gap-2 text-sm"
                    ><input
                        v-model="form.active"
                        type="checkbox"
                        class="size-4"
                    />
                    Origem ativa</label
                >
                <label class="flex items-center gap-2 text-sm"
                    ><input
                        v-model="form.auto_issue"
                        type="checkbox"
                        class="size-4"
                    />
                    Emitir automaticamente as notas do mês anterior</label
                >
                <Field
                    v-if="form.auto_issue"
                    label="Dia do mês para emitir"
                    :error="form.errors.issue_day"
                    ><Input
                        v-model="form.issue_day"
                        type="number"
                        min="1"
                        max="28"
                /></Field>
            </section>

            <div>
                <Button type="submit" :disabled="form.processing"
                    >Salvar</Button
                >
            </div>
        </form>
    </PageShell>
</template>
