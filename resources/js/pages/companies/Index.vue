<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import PageShell from '@/components/fiscal/PageShell.vue';
import { Button } from '@/components/ui/button';
import { create, index, switchMethod } from '@/routes/companies';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Empresas', href: index() }] },
});

defineProps<{
    companies: {
        id: number;
        name: string;
        legal_name: string;
        cnpj: string;
        tax_regime: string;
        environment: string;
        driver: string;
        role: string;
        active: boolean;
    }[];
}>();
</script>

<template>
    <Head title="Empresas" />
    <PageShell
        title="Empresas"
        description="Cada empresa tem seus próprios dados fiscais, certificado, numeração de notas e origens de receita."
    >
        <template #actions>
            <Button as-child><Link :href="create()">Nova empresa</Link></Button>
        </template>
        <div class="overflow-x-auto rounded-xl border">
            <table class="w-full text-sm">
                <thead
                    class="bg-muted/50 text-left text-xs text-muted-foreground"
                >
                    <tr>
                        <th class="px-3 py-2 font-medium">Empresa</th>
                        <th class="px-3 py-2 font-medium">CNPJ</th>
                        <th class="px-3 py-2 font-medium">Regime</th>
                        <th class="px-3 py-2 font-medium">Emissão</th>
                        <th class="px-3 py-2 font-medium">Seu papel</th>
                        <th class="px-3 py-2" />
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="c in companies" :key="c.id" class="border-t">
                        <td class="px-3 py-2">
                            <p class="font-medium">{{ c.name }}</p>
                            <p class="text-xs text-muted-foreground">
                                {{ c.legal_name }}
                            </p>
                        </td>
                        <td class="px-3 py-2 tabular-nums">{{ c.cnpj }}</td>
                        <td class="px-3 py-2">{{ c.tax_regime }}</td>
                        <td class="px-3 py-2">
                            {{
                                c.driver === 'fake'
                                    ? 'Simulação'
                                    : c.environment
                            }}
                        </td>
                        <td class="px-3 py-2">{{ c.role }}</td>
                        <td class="px-3 py-2 text-right">
                            <Button
                                size="sm"
                                variant="outline"
                                @click="router.post(switchMethod(c.id).url)"
                                >Abrir</Button
                            >
                        </td>
                    </tr>
                    <tr v-if="!companies.length">
                        <td
                            colspan="6"
                            class="px-3 py-8 text-center text-muted-foreground"
                        >
                            Nenhuma empresa ainda.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </PageShell>
</template>
