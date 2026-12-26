<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    Boxes,
    Building2,
    ClipboardList,
    CreditCard,
    FileSearch,
    LayoutGrid,
    PanelsTopLeft,
    Store,
    Users,
} from '@lucide/vue';
import { usePage } from '@inertiajs/vue3';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';

const page = usePage<{
    navigation: {
        contextLabel: string;
        contextName: string;
        groups: {
            title: string;
            items: { title: string; href: string; iconKey: string }[];
        }[];
    };
}>();
const icons = {
    dashboard: LayoutGrid,
    tenants: Building2,
    catalog: Boxes,
    plans: CreditCard,
    billing: CreditCard,
    invitations: Users,
    landing: PanelsTopLeft,
    audit: FileSearch,
    inventory: Boxes,
    'inventory-dashboard': PanelsTopLeft,
    controls: ClipboardList,
    transfers: Building2,
    pos: Store,
    sales: ClipboardList,
    shifts: ClipboardList,
    reports: PanelsTopLeft,
};
const homeHref = page.props.navigation.groups[0]?.items[0]?.href ?? dashboard();
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child class="rounded-xl">
                        <Link :href="homeHref">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <div
                class="mx-3 mb-2 rounded-xl border border-sidebar-border/80 bg-sidebar-accent/60 px-3 py-3"
            >
                <div class="mb-2 flex items-center gap-2">
                    <span
                        class="size-2 rounded-full bg-sidebar-primary"
                        aria-hidden="true"
                    ></span>
                    <p
                        class="text-[10px] font-bold tracking-[0.14em] text-sidebar-primary uppercase"
                    >
                        {{ page.props.navigation.contextLabel }}
                    </p>
                </div>
                <p
                    class="truncate text-sm font-semibold"
                    :title="page.props.navigation.contextName"
                >
                    {{ page.props.navigation.contextName }}
                </p>
            </div>
            <NavMain
                v-for="group in page.props.navigation.groups"
                :key="group.title"
                :title="group.title"
                :items="
                    group.items.map((item) => ({
                        ...item,
                        icon: icons[item.iconKey as keyof typeof icons],
                    }))
                "
            />
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
