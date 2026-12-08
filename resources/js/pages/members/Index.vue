<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Field from '@/components/fiscal/Field.vue';
import NativeSelect from '@/components/fiscal/NativeSelect.vue';
import PageShell from '@/components/fiscal/PageShell.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { destroy, index, store, update } from '@/routes/members';
import type { Option } from '@/types';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Membros', href: index() }] },
});

defineProps<{
    members: { id: number; name: string; email: string; role: string }[];
    roles: Option[];
}>();

const page = usePage();
const canManage = computed(() => page.props.tenant?.can.manage);
const form = useForm({ email: '', role: 'operator' });

function add() {
    form.post(store().url, {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
}
function changeRole(id: number, role: string) {
    router.put(update(id).url, { role }, { preserveScroll: true });
}
function remove(id: number) {
    if (confirm('Remover o acesso desta pessoa à empresa?'))
        router.delete(destroy(id).url, { preserveScroll: true });
}
</script>

<template>
    <Head title="Membros" />
    <PageShell
        title="Membros"
        description="Proprietários e administradores configuram a empresa; operadores importam, emitem e apuram; leitura só consulta."
    >
        <form
            v-if="canManage"
            class="flex flex-wrap items-end gap-3 rounded-xl border bg-card p-4"
            @submit.prevent="add"
        >
            <Field
                class="min-w-64 flex-1"
                label="E-mail de um usuário já cadastrado"
                :error="form.errors.email"
                ><Input v-model="form.email" type="email" required
            /></Field>
            <Field label="Papel" :error="form.errors.role"
                ><NativeSelect v-model="form.role" :options="roles"
            /></Field>
            <Button type="submit" :disabled="form.processing">Adicionar</Button>
        </form>

        <div class="overflow-x-auto rounded-xl border">
            <table class="w-full text-sm">
                <thead
                    class="bg-muted/50 text-left text-xs text-muted-foreground"
                >
                    <tr>
                        <th class="px-3 py-2 font-medium">Nome</th>
                        <th class="px-3 py-2 font-medium">E-mail</th>
                        <th class="px-3 py-2 font-medium">Papel</th>
                        <th />
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="m in members" :key="m.id" class="border-t">
                        <td class="px-3 py-2 font-medium">{{ m.name }}</td>
                        <td class="px-3 py-2">{{ m.email }}</td>
                        <td class="px-3 py-2">
                            <NativeSelect
                                v-if="canManage"
                                class="max-w-48"
                                :model-value="m.role"
                                :options="roles"
                                @update:model-value="
                                    (v) => changeRole(m.id, String(v))
                                "
                            />
                            <span v-else>{{
                                roles.find((r) => r.value === m.role)?.label
                            }}</span>
                        </td>
                        <td class="px-3 py-2 text-right">
                            <Button
                                v-if="canManage"
                                size="sm"
                                variant="ghost"
                                @click="remove(m.id)"
                                >Remover</Button
                            >
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </PageShell>
</template>
