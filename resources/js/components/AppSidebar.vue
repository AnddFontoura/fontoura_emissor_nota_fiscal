<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import {
    Building2,
    Calculator,
    Database,
    FileCheck2,
    FileKey2,
    LayoutGrid,
    ReceiptText,
    Tags,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import CompanySwitcher from '@/components/fiscal/CompanySwitcher.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { index as certificates } from '@/routes/certificates';
import { edit as company } from '@/routes/company';
import { index as invoices } from '@/routes/invoices';
import { index as members } from '@/routes/members';
import { index as revenue } from '@/routes/revenue';
import { index as serviceProfiles } from '@/routes/service-profiles';
import { index as sources } from '@/routes/sources';
import { index as taxes } from '@/routes/taxes';
import type { NavItem } from '@/types';

const page = usePage();
const hasCompany = computed(() => !!page.props.tenant?.company);

const operationItems: NavItem[] = [
    { title: 'Painel', href: dashboard(), icon: LayoutGrid },
    { title: 'Receitas da plataforma', href: revenue(), icon: ReceiptText },
    { title: 'Notas fiscais', href: invoices(), icon: FileCheck2 },
    { title: 'Apuração e guias', href: taxes(), icon: Calculator },
];

const settingsItems: NavItem[] = [
    { title: 'Empresa', href: company(), icon: Building2 },
    { title: 'Certificados', href: certificates(), icon: FileKey2 },
    { title: 'Perfis de serviço', href: serviceProfiles(), icon: Tags },
    { title: 'Origens de receita', href: sources(), icon: Database },
    { title: 'Membros', href: members(), icon: Users },
];
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <CompanySwitcher />
        </SidebarHeader>

        <SidebarContent v-if="hasCompany">
            <NavMain :items="operationItems" label="Operação" />
            <NavMain :items="settingsItems" label="Configuração" />
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
