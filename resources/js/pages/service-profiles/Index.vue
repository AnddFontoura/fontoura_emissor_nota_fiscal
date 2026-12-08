<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Field from '@/components/fiscal/Field.vue';
import PageShell from '@/components/fiscal/PageShell.vue';
import TextArea from '@/components/fiscal/TextArea.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { percent } from '@/lib/format';
import { destroy, index, store, update } from '@/routes/service-profiles';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Perfis de serviço', href: index() }] },
});

type Profile = {
    id: number;
    name: string;
    national_tax_code: string;
    municipal_tax_code: string | null;
    nbs_code: string | null;
    description_template: string;
    iss_rate: string;
    iss_withheld: boolean;
    revenue_types: string[] | null;
    is_default: boolean;
};

const props = defineProps<{
    profiles: Profile[];
    revenueTypes: Record<string, string>;
}>();

const page = usePage();
const canManage = computed(() => page.props.tenant?.can.manage);
const editing = ref<number | null>(null);
const showForm = ref(props.profiles.length === 0);

const blank = {
    name: 'Intermediação de serviços esportivos',
    national_tax_code: '',
    municipal_tax_code: '',
    nbs_code: '',
    description_template:
        'Taxa de serviço da plataforma ({types}) referente à competência {competence} - {count} operação(ões).',
    iss_rate: '2.00',
    iss_withheld: false,
    revenue_types: [] as string[],
    is_default: props.profiles.length === 0,
};
const form = useForm({ ...blank });

function edit(p: Profile) {
    editing.value = p.id;
    showForm.value = true;
    Object.assign(form, {
        ...p,
        municipal_tax_code: p.municipal_tax_code ?? '',
        nbs_code: p.nbs_code ?? '',
        revenue_types: p.revenue_types ?? [],
    });
}
function cancel() {
    editing.value = null;
    showForm.value = false;
    form.defaults({ ...blank });
    form.reset();
    form.clearErrors();
}
function submit() {
    const opts = { preserveScroll: true, onSuccess: cancel };
    if (editing.value) {
        form.put(update(editing.value).url, opts);
    } else {
        form.post(store().url, opts);
    }
}
function remove(id: number) {
    if (confirm('Excluir este perfil?'))
        router.delete(destroy(id).url, { preserveScroll: true });
}
</script>

<template>
    <Head title="Perfis de serviço" />
    <PageShell
        title="Perfis de serviço"
        description="Como cada tipo de receita da plataforma aparece na nota: código de tributação nacional (LC 116), descrição e ISS. Confirme os códigos com seu contador e com o município."
    >
        <template #actions>
            <Button v-if="canManage && !showForm" @click="showForm = true"
                >Novo perfil</Button
            >
        </template>

        <form
            v-if="showForm && canManage"
            class="grid gap-4 rounded-xl border bg-card p-4 sm:grid-cols-4"
            @submit.prevent="submit"
        >
            <Field class="sm:col-span-2" label="Nome" :error="form.errors.name"
                ><Input v-model="form.name" required
            /></Field>
            <Field
                label="Código de tributação nacional (cTribNac)"
                :error="form.errors.national_tax_code"
                hint="6 dígitos. Ex.: 100501 (intermediação)"
                ><Input v-model="form.national_tax_code" maxlength="6" required
            /></Field>
            <Field
                label="Código municipal (cTribMun)"
                :error="form.errors.municipal_tax_code"
                ><Input v-model="form.municipal_tax_code" maxlength="3"
            /></Field>
            <Field label="Código NBS" :error="form.errors.nbs_code"
                ><Input v-model="form.nbs_code" maxlength="9"
            /></Field>
            <Field label="Alíquota de ISS (%)" :error="form.errors.iss_rate"
                ><Input
                    v-model="form.iss_rate"
                    type="number"
                    step="0.01"
                    min="0"
                    max="5"
            /></Field>
            <label class="flex items-center gap-2 self-center text-sm"
                ><input
                    v-model="form.iss_withheld"
                    type="checkbox"
                    class="size-4"
                />
                ISS retido pelo tomador</label
            >
            <label class="flex items-center gap-2 self-center text-sm"
                ><input
                    v-model="form.is_default"
                    type="checkbox"
                    class="size-4"
                />
                Perfil padrão</label
            >
            <Field
                class="sm:col-span-4"
                label="Descrição do serviço"
                :error="form.errors.description_template"
                hint="Variáveis: {payer}, {competence}, {count}, {types}, {amount}"
            >
                <TextArea v-model="form.description_template" />
            </Field>
            <fieldset class="sm:col-span-4">
                <legend class="mb-2 text-sm font-medium">
                    Tipos de receita atendidos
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
            <div class="flex gap-2 sm:col-span-4">
                <Button type="submit" :disabled="form.processing"
                    >Salvar</Button
                >
                <Button type="button" variant="ghost" @click="cancel"
                    >Cancelar</Button
                >
            </div>
        </form>

        <div class="grid gap-3 lg:grid-cols-2">
            <div
                v-for="p in profiles"
                :key="p.id"
                class="rounded-xl border bg-card p-4"
            >
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <p class="font-medium">
                            {{ p.name }}
                            <span
                                v-if="p.is_default"
                                class="ml-1 rounded bg-muted px-1.5 py-0.5 text-xs"
                                >padrão</span
                            >
                        </p>
                        <p class="text-xs text-muted-foreground">
                            cTribNac {{ p.national_tax_code }} · ISS
                            {{ percent(Number(p.iss_rate))
                            }}{{ p.iss_withheld ? ' (retido)' : '' }}
                        </p>
                    </div>
                    <div v-if="canManage" class="flex gap-1">
                        <Button size="sm" variant="outline" @click="edit(p)"
                            >Editar</Button
                        >
                        <Button size="sm" variant="ghost" @click="remove(p.id)"
                            >Excluir</Button
                        >
                    </div>
                </div>
                <p class="mt-2 text-sm">{{ p.description_template }}</p>
                <p class="mt-2 text-xs text-muted-foreground">
                    {{
                        p.revenue_types?.length
                            ? p.revenue_types
                                  .map((t) => revenueTypes[t] ?? t)
                                  .join(', ')
                            : 'Todos os tipos de receita'
                    }}
                </p>
            </div>
        </div>
    </PageShell>
</template>
