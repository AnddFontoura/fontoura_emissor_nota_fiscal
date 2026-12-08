<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { Building2, ChevronsUpDown, Plus } from '@lucide/vue';
import { computed } from 'vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { create, switchMethod } from '@/routes/companies';

const page = usePage();
const tenant = computed(() => page.props.tenant);

function select(id: number) {
    router.post(switchMethod(id).url);
}
</script>

<template>
    <SidebarMenu>
        <SidebarMenuItem>
            <DropdownMenu>
                <DropdownMenuTrigger as-child>
                    <SidebarMenuButton
                        size="lg"
                        class="data-[state=open]:bg-sidebar-accent"
                    >
                        <div
                            class="flex aspect-square size-8 items-center justify-center rounded-md bg-sidebar-primary text-sidebar-primary-foreground"
                        >
                            <Building2 class="size-4" />
                        </div>
                        <div
                            class="grid flex-1 text-left text-sm leading-tight"
                        >
                            <span class="truncate font-semibold">{{
                                tenant?.company?.name ?? 'Sem empresa'
                            }}</span>
                            <span
                                class="truncate text-xs text-muted-foreground"
                                >{{ tenant?.company?.cnpj }}</span
                            >
                        </div>
                        <ChevronsUpDown class="ml-auto size-4" />
                    </SidebarMenuButton>
                </DropdownMenuTrigger>
                <DropdownMenuContent class="min-w-60" align="start">
                    <DropdownMenuLabel class="text-xs text-muted-foreground"
                        >Empresas</DropdownMenuLabel
                    >
                    <DropdownMenuItem
                        v-for="c in tenant?.companies ?? []"
                        :key="c.id"
                        :class="{
                            'font-semibold': c.id === tenant?.company?.id,
                        }"
                        @select="select(c.id)"
                    >
                        {{ c.name }}
                    </DropdownMenuItem>
                    <DropdownMenuSeparator />
                    <DropdownMenuItem as-child>
                        <Link :href="create()" class="flex items-center gap-2"
                            ><Plus class="size-4" /> Nova empresa</Link
                        >
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </SidebarMenuItem>
    </SidebarMenu>
</template>
