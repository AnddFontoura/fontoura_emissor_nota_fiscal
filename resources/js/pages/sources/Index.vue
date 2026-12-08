<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import PageShell from '@/components/fiscal/PageShell.vue';
import StatusBadge from '@/components/fiscal/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { index as revenue } from '@/routes/revenue';
import { create, destroy, edit, index, sync, test } from '@/routes/sources';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Origens de receita', href: index() }] },
});

defineProps<{
    sources: {
        id: number;
        name: string;
        driver: string;
        database: string;
        value_basis: string;
        grouping: string;
        auto_import: boolean;
        auto_issue: boolean;
        active: boolean;
        last_synced_at: string | null;
        last_error: string | null;
        entries_count: number;
        pending_count: number;
    }[];
}>();

const page = usePage();
const can = computed(() => page.props.tenant?.can);
const post = (url: string) => router.post(url, {}, { preserveScroll: true });
</script>

<template>
    <Head title="Origens de receita" />
    <PageShell
        title="Origens de receita"
        description="De onde vem a receita da plataforma. A integração lê o banco do Sisbrasfute em modo somente leitura (tabelas system_revenue e wallet_transactions)."
    >
        <template #actions>
            <Button v-if="can?.manage" as-child
                ><Link :href="create()">Nova origem</Link></Button
            >
        </template>

        <div class="grid gap-3">
            <div
                v-for="s in sources"
                :key="s.id"
                class="rounded-xl border bg-card p-4"
            >
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="font-medium">
                            {{ s.name }}
                            <StatusBadge
                                v-if="!s.active"
                                status="draft"
                                label="Inativa"
                                class="ml-1"
                            />
                        </p>
                        <p class="text-xs text-muted-foreground">
                            {{ s.driver }} · {{ s.database }}
                        </p>
                        <p class="mt-1 text-xs text-muted-foreground">
                            Base da nota:
                            <span class="text-foreground">{{
                                s.value_basis
                            }}</span>
                            · {{ s.grouping }} · Importação
                            {{ s.auto_import ? 'automática' : 'manual' }} ·
                            Emissão {{ s.auto_issue ? 'automática' : 'manual' }}
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-1">
                        <Button
                            v-if="can?.manage"
                            size="sm"
                            variant="outline"
                            @click="post(test(s.id).url)"
                            >Testar conexão</Button
                        >
                        <Button
                            v-if="can?.operate"
                            size="sm"
                            variant="outline"
                            @click="post(sync(s.id).url)"
                            >Importar agora</Button
                        >
                        <Button
                            v-if="can?.manage"
                            size="sm"
                            variant="ghost"
                            as-child
                            ><Link :href="edit(s.id)">Editar</Link></Button
                        >
                        <Button
                            v-if="can?.manage && !s.entries_count"
                            size="sm"
                            variant="ghost"
                            @click="router.delete(destroy(s.id).url)"
                            >Excluir</Button
                        >
                    </div>
                </div>
                <div class="mt-3 flex flex-wrap gap-4 text-sm">
                    <span>{{ s.entries_count }} receita(s) importada(s)</span>
                    <Link
                        :href="
                            revenue({
                                query: { source: s.id, status: 'pending' },
                            })
                        "
                        class="underline underline-offset-4"
                        >{{ s.pending_count }} pendente(s)</Link
                    >
                    <span class="text-muted-foreground"
                        >Última importação:
                        {{ s.last_synced_at ?? 'nunca' }}</span
                    >
                </div>
                <p
                    v-if="s.last_error"
                    class="mt-2 rounded-md bg-red-50 px-2 py-1 text-xs text-red-700 dark:bg-red-950/40 dark:text-red-300"
                >
                    {{ s.last_error }}
                </p>
            </div>
            <p
                v-if="!sources.length"
                class="rounded-xl border p-8 text-center text-sm text-muted-foreground"
            >
                Nenhuma origem configurada.
            </p>
        </div>
    </PageShell>
</template>
