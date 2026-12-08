<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { ShieldCheck } from '@lucide/vue';
import { computed } from 'vue';
import Field from '@/components/fiscal/Field.vue';
import PageShell from '@/components/fiscal/PageShell.vue';
import StatusBadge from '@/components/fiscal/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { activate, destroy, index, store } from '@/routes/certificates';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Certificados', href: index() }] },
});

defineProps<{
    certificates: {
        id: number;
        alias: string | null;
        subject_name: string;
        issuer_name: string | null;
        document: string | null;
        valid_from: string;
        valid_to: string;
        days_to_expire: number;
        expired: boolean;
        is_active: boolean;
        thumbprint: string;
    }[];
    warningDays: number;
}>();

const page = usePage();
const canManage = computed(() => page.props.tenant?.can.manage);
const form = useForm<{ file: File | null; password: string; alias: string }>({
    file: null,
    password: '',
    alias: '',
});

function upload() {
    form.post(store().url, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
}
function remove(id: number) {
    if (
        confirm('Excluir este certificado? Notas já emitidas não são afetadas.')
    )
        router.delete(destroy(id).url, { preserveScroll: true });
}
</script>

<template>
    <Head title="Certificados" />
    <PageShell
        title="Certificados digitais"
        description="Certificado A1 (e-CNPJ ICP-Brasil) usado para assinar a DPS e autenticar na Sefin Nacional. O arquivo e a senha ficam criptografados no banco."
    >
        <form
            v-if="canManage"
            class="grid gap-4 rounded-xl border bg-card p-4 sm:grid-cols-4 sm:items-end"
            @submit.prevent="upload"
        >
            <Field
                class="sm:col-span-2"
                label="Arquivo .pfx / .p12"
                :error="form.errors.file"
            >
                <Input
                    type="file"
                    accept=".pfx,.p12"
                    required
                    @input="
                        form.file =
                            ($event.target as HTMLInputElement).files?.[0] ??
                            null
                    "
                />
            </Field>
            <Field label="Senha do certificado" :error="form.errors.password"
                ><Input
                    v-model="form.password"
                    type="password"
                    required
                    autocomplete="off"
            /></Field>
            <Field label="Apelido (opcional)" :error="form.errors.alias"
                ><Input v-model="form.alias" placeholder="Ex.: A1 2026"
            /></Field>
            <div class="flex items-center gap-3 sm:col-span-4">
                <Button type="submit" :disabled="form.processing || !form.file"
                    ><ShieldCheck class="size-4" /> Validar e enviar</Button
                >
                <p class="text-xs text-muted-foreground">
                    Verificamos senha, validade e se o CNPJ do certificado é o
                    da empresa. Um certificado mais novo assume automaticamente.
                </p>
            </div>
        </form>

        <div class="overflow-x-auto rounded-xl border">
            <table class="w-full text-sm">
                <thead
                    class="bg-muted/50 text-left text-xs text-muted-foreground"
                >
                    <tr>
                        <th class="px-3 py-2 font-medium">Titular</th>
                        <th class="px-3 py-2 font-medium">Emissor</th>
                        <th class="px-3 py-2 font-medium">Validade</th>
                        <th class="px-3 py-2 font-medium">Situação</th>
                        <th class="px-3 py-2" />
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="c in certificates" :key="c.id" class="border-t">
                        <td class="px-3 py-2">
                            <p class="font-medium">
                                {{ c.alias || c.subject_name }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ c.subject_name }} · SHA-1
                                {{ c.thumbprint.slice(0, 16) }}…
                            </p>
                        </td>
                        <td class="px-3 py-2 text-xs">{{ c.issuer_name }}</td>
                        <td class="px-3 py-2 tabular-nums">
                            {{ c.valid_from }} a {{ c.valid_to }}
                            <p
                                v-if="!c.expired"
                                class="text-xs"
                                :class="
                                    c.days_to_expire <= warningDays
                                        ? 'text-amber-600'
                                        : 'text-muted-foreground'
                                "
                            >
                                {{ c.days_to_expire }} dia(s) restantes
                            </p>
                        </td>
                        <td class="px-3 py-2">
                            <StatusBadge
                                v-if="c.expired"
                                status="error"
                                label="Vencido"
                            />
                            <StatusBadge
                                v-else-if="c.is_active"
                                status="authorized"
                                label="Ativo"
                            />
                            <StatusBadge
                                v-else
                                status="draft"
                                label="Inativo"
                            />
                        </td>
                        <td class="px-3 py-2 text-right whitespace-nowrap">
                            <template v-if="canManage">
                                <Button
                                    v-if="!c.is_active && !c.expired"
                                    size="sm"
                                    variant="outline"
                                    @click="
                                        router.post(
                                            activate(c.id).url,
                                            {},
                                            { preserveScroll: true },
                                        )
                                    "
                                    >Ativar</Button
                                >
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    @click="remove(c.id)"
                                    >Excluir</Button
                                >
                            </template>
                        </td>
                    </tr>
                    <tr v-if="!certificates.length">
                        <td
                            colspan="5"
                            class="px-3 py-8 text-center text-muted-foreground"
                        >
                            Nenhum certificado enviado.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </PageShell>
</template>
