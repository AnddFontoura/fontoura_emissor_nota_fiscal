<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import Field from '@/components/fiscal/Field.vue';
import NativeSelect from '@/components/fiscal/NativeSelect.vue';
import PageShell from '@/components/fiscal/PageShell.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { store } from '@/routes/companies';
import { edit, update } from '@/routes/company';
import type { Option } from '@/types';

type Company = Record<string, any> | null;

const props = defineProps<{
    company: Company;
    taxRegimes: Option[];
    environments: Option[];
    drivers: Option[];
    specialRegimes: Option<number>[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Empresa', href: edit() }] },
});

const c = props.company ?? {};
const form = useForm({
    legal_name: c.legal_name ?? '',
    trade_name: c.trade_name ?? '',
    cnpj: c.cnpj ?? '',
    municipal_registration: c.municipal_registration ?? '',
    state_registration: c.state_registration ?? '',
    email: c.email ?? '',
    phone: c.phone ?? '',
    zip_code: c.zip_code ?? '',
    street: c.street ?? '',
    number: c.number ?? '',
    complement: c.complement ?? '',
    district: c.district ?? '',
    city_name: c.city_name ?? '',
    city_ibge_code: c.city_ibge_code ?? '',
    state: c.state ?? '',
    tax_regime: c.tax_regime ?? 'simples_nacional',
    simples_annex: c.simples_annex ?? 'III',
    use_fator_r: c.use_fator_r ?? true,
    special_tax_regime: c.special_tax_regime ?? 0,
    mei_monthly_das_cents: c.mei_monthly_das_cents ?? null,
    nfse_driver: c.nfse_driver ?? 'fake',
    nfse_environment: c.nfse_environment ?? 'homologacao',
    dps_series: c.dps_series ?? '1',
    next_dps_number: c.next_dps_number ?? null,
});

const isEdit = computed(() => !!props.company);
const meiReais = computed({
    get: () =>
        form.mei_monthly_das_cents ? form.mei_monthly_das_cents / 100 : '',
    set: (v: string | number) =>
        (form.mei_monthly_das_cents =
            v === '' ? null : Math.round(Number(v) * 100)),
});

/** Busca endereço e código IBGE pelo CEP (ViaCEP). */
async function lookupCep() {
    const cep = String(form.zip_code).replace(/\D/g, '');
    if (cep.length !== 8) return;
    try {
        const r = await fetch(`https://viacep.com.br/ws/${cep}/json/`);
        const d = await r.json();
        if (d.erro) return;
        form.street ||= d.logradouro;
        form.district ||= d.bairro;
        form.city_name = d.localidade;
        form.state = d.uf;
        form.city_ibge_code = d.ibge;
    } catch {
        /* sem rede: preenchimento manual */
    }
}

function submit() {
    if (isEdit.value) {
        form.put(update().url, { preserveScroll: true });
    } else {
        form.post(store().url);
    }
}
</script>

<template>
    <Head :title="isEdit ? 'Empresa' : 'Nova empresa'" />
    <PageShell
        :title="isEdit ? 'Dados da empresa' : 'Nova empresa'"
        description="Dados do prestador usados na DPS. Confira com o cadastro municipal antes de emitir em produção."
    >
        <form class="grid max-w-4xl gap-8" @submit.prevent="submit">
            <section class="grid gap-4 sm:grid-cols-2">
                <h2 class="text-sm font-semibold sm:col-span-2">
                    Identificação
                </h2>
                <Field label="Razão social" :error="form.errors.legal_name"
                    ><Input v-model="form.legal_name" required
                /></Field>
                <Field label="Nome fantasia" :error="form.errors.trade_name"
                    ><Input v-model="form.trade_name"
                /></Field>
                <Field label="CNPJ" :error="form.errors.cnpj"
                    ><Input
                        v-model="form.cnpj"
                        required
                        placeholder="00.000.000/0000-00"
                /></Field>
                <Field
                    label="Inscrição municipal"
                    :error="form.errors.municipal_registration"
                    ><Input v-model="form.municipal_registration"
                /></Field>
                <Field label="E-mail fiscal" :error="form.errors.email"
                    ><Input v-model="form.email" type="email"
                /></Field>
                <Field label="Telefone" :error="form.errors.phone"
                    ><Input v-model="form.phone"
                /></Field>
            </section>

            <section class="grid gap-4 sm:grid-cols-6">
                <h2 class="text-sm font-semibold sm:col-span-6">Endereço</h2>
                <Field
                    class="sm:col-span-2"
                    label="CEP"
                    :error="form.errors.zip_code"
                    hint="Preenche cidade e código IBGE"
                    ><Input v-model="form.zip_code" @blur="lookupCep"
                /></Field>
                <Field
                    class="sm:col-span-3"
                    label="Logradouro"
                    :error="form.errors.street"
                    ><Input v-model="form.street"
                /></Field>
                <Field
                    class="sm:col-span-1"
                    label="Número"
                    :error="form.errors.number"
                    ><Input v-model="form.number"
                /></Field>
                <Field
                    class="sm:col-span-2"
                    label="Complemento"
                    :error="form.errors.complement"
                    ><Input v-model="form.complement"
                /></Field>
                <Field
                    class="sm:col-span-2"
                    label="Bairro"
                    :error="form.errors.district"
                    ><Input v-model="form.district"
                /></Field>
                <Field
                    class="sm:col-span-2"
                    label="Cidade"
                    :error="form.errors.city_name"
                    ><Input v-model="form.city_name"
                /></Field>
                <Field
                    class="sm:col-span-2"
                    label="Código IBGE do município"
                    :error="form.errors.city_ibge_code"
                    ><Input
                        v-model="form.city_ibge_code"
                        required
                        maxlength="7"
                /></Field>
                <Field
                    class="sm:col-span-1"
                    label="UF"
                    :error="form.errors.state"
                    ><Input v-model="form.state" required maxlength="2"
                /></Field>
            </section>

            <section class="grid gap-4 sm:grid-cols-2">
                <h2 class="text-sm font-semibold sm:col-span-2">Tributação</h2>
                <Field label="Regime tributário" :error="form.errors.tax_regime"
                    ><NativeSelect
                        v-model="form.tax_regime"
                        :options="taxRegimes"
                /></Field>
                <Field
                    label="Regime especial (regEspTrib)"
                    :error="form.errors.special_tax_regime"
                    ><NativeSelect
                        v-model="form.special_tax_regime"
                        :options="specialRegimes"
                /></Field>
                <template v-if="form.tax_regime === 'simples_nacional'">
                    <Field
                        label="Anexo do Simples"
                        :error="form.errors.simples_annex"
                        hint="Usado quando não houver folha informada para o Fator R"
                    >
                        <NativeSelect
                            v-model="form.simples_annex"
                            :options="[
                                { value: 'III', label: 'Anexo III' },
                                { value: 'V', label: 'Anexo V' },
                            ]"
                        />
                    </Field>
                    <label class="flex items-center gap-2 self-center text-sm">
                        <input
                            v-model="form.use_fator_r"
                            type="checkbox"
                            class="size-4"
                        />
                        Decidir o anexo pelo Fator R quando a folha for
                        informada
                    </label>
                </template>
                <Field
                    v-if="form.tax_regime === 'mei'"
                    label="Valor mensal do DAS-MEI (R$)"
                    :error="form.errors.mei_monthly_das_cents"
                    ><Input
                        v-model="meiReais"
                        type="number"
                        step="0.01"
                        min="0"
                /></Field>
            </section>

            <section class="grid gap-4 sm:grid-cols-2">
                <h2 class="text-sm font-semibold sm:col-span-2">
                    Emissão de NFS-e
                </h2>
                <Field label="Emissor" :error="form.errors.nfse_driver"
                    ><NativeSelect
                        v-model="form.nfse_driver"
                        :options="drivers"
                /></Field>
                <Field label="Ambiente" :error="form.errors.nfse_environment"
                    ><NativeSelect
                        v-model="form.nfse_environment"
                        :options="environments"
                /></Field>
                <Field label="Série da DPS" :error="form.errors.dps_series"
                    ><Input v-model="form.dps_series" maxlength="5"
                /></Field>
                <Field
                    v-if="isEdit"
                    label="Próximo número da DPS"
                    hint="Só é possível avançar a numeração, nunca voltar."
                    ><Input
                        v-model="form.next_dps_number"
                        type="number"
                        min="1"
                /></Field>
            </section>

            <div class="flex gap-2">
                <Button type="submit" :disabled="form.processing">{{
                    isEdit ? 'Salvar' : 'Cadastrar empresa'
                }}</Button>
            </div>
        </form>
    </PageShell>
</template>
