<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { FlaskConical, TriangleAlert } from '@lucide/vue';
import { computed } from 'vue';
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import { Toaster } from '@/components/ui/sonner';
import { index as certificates } from '@/routes/certificates';
import { edit as company } from '@/routes/company';
import type { BreadcrumbItem } from '@/types';

type Props = {
    breadcrumbs?: BreadcrumbItem[];
};

withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});

const page = usePage();
const tenant = computed(() => page.props.tenant);
const isSimulation = computed(
    () =>
        tenant.value?.company &&
        (tenant.value.company.driver === 'fake' ||
            tenant.value.company.environment === 'homologacao'),
);
</script>

<template>
    <AppShell variant="sidebar">
        <AppSidebar />
        <AppContent variant="sidebar" class="min-w-0 overflow-x-clip">
            <AppSidebarHeader :breadcrumbs="breadcrumbs" />
            <div
                v-if="tenant?.certificateWarning"
                class="mx-4 mt-2 flex items-center gap-2 rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-200"
            >
                <TriangleAlert class="size-4 shrink-0" />
                <span>{{ tenant.certificateWarning }}</span>
                <Link
                    :href="certificates()"
                    class="ml-auto font-medium underline underline-offset-4"
                    >Certificados</Link
                >
            </div>
            <div
                v-if="isSimulation"
                class="mx-4 mt-2 flex items-center gap-2 rounded-lg border border-sky-300 bg-sky-50 px-3 py-2 text-sm text-sky-900 dark:border-sky-800 dark:bg-sky-950/40 dark:text-sky-200"
            >
                <FlaskConical class="size-4 shrink-0" />
                <span>
                    {{
                        tenant?.company?.driver === 'fake'
                            ? 'Modo simulação: as notas não são enviadas à Sefin e não têm validade fiscal.'
                            : 'Ambiente de homologação (produção restrita): notas sem validade fiscal.'
                    }}
                </span>
                <Link
                    :href="company()"
                    class="ml-auto font-medium underline underline-offset-4"
                    >Configurar</Link
                >
            </div>
            <slot />
        </AppContent>
        <Toaster />
    </AppShell>
</template>
