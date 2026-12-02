import { Link, usePage } from '@inertiajs/react';
import { Building2, LayoutGrid } from 'lucide-react';
import ProjectController from '@/actions/App/Modules/Project/Http/Controllers/ProjectController';
import WorkspaceController from '@/actions/App/Modules/Workspace/Http/Controllers/WorkspaceController';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useTranslation } from '@/hooks/use-translation';
import { dashboard } from '@/routes';
import type { NavEntry, NavItem } from '@/types';

export function AppSidebar() {
    const { currentWorkspace } = usePage().props;
    const { t } = useTranslation();

    // Inside a workspace the sidebar is scoped to it; projects will nest here (M01).
    let items: NavEntry[] = [
        { title: 'nav.dashboard', href: dashboard(), icon: LayoutGrid },
    ];

    if (currentWorkspace) {
        const workspace = { workspace: currentWorkspace.id };
        const children: NavItem[] = [
            {
                title: 'nav.overview',
                href: WorkspaceController.show(workspace),
            },
            {
                title: 'projects.title',
                href: ProjectController.index(workspace),
            },
        ];

        if (currentWorkspace.canUpdate) {
            children.push({
                title: 'workspace.settings',
                href: WorkspaceController.edit(workspace),
            });
        }

        items = [{ title: 'nav.workspace', icon: Building2, items: children }];
    }

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain
                    label={currentWorkspace?.name ?? t('nav.platform')}
                    items={items}
                />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
