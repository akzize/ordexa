import { Link, usePage } from '@inertiajs/react';
import { FolderKanban, LayoutDashboard, Settings } from 'lucide-react';
import ProjectController from '@/actions/App/Modules/Project/Http/Controllers/ProjectController';
import WorkspaceController from '@/actions/App/Modules/Workspace/Http/Controllers/WorkspaceController';
import AppLogoIcon from '@/components/app-logo-icon';
import { NavMain } from '@/components/nav-main';
import { NavProjects } from '@/components/nav-projects';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarTrigger,
    useSidebar,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useTranslation } from '@/hooks/use-translation';
import { dashboard } from '@/routes';
import type { NavItem } from '@/types';

export function AppSidebar() {
    const { currentWorkspace, workspaceNav, name } = usePage().props;
    const { t } = useTranslation();
    const { isCurrentUrl } = useCurrentUrl();
    const { isMobile, setOpenMobile } = useSidebar();

    const workspace = currentWorkspace
        ? { workspace: currentWorkspace.id }
        : null;

    // Outside a workspace (account settings) the dashboard link reopens the user's workspace.
    const items: NavItem[] = workspace
        ? [
              {
                  title: 'nav.dashboard',
                  href: WorkspaceController.show(workspace),
                  icon: LayoutDashboard,
              },
              {
                  title: 'projects.title',
                  href: ProjectController.index(workspace),
                  icon: FolderKanban,
              },
          ]
        : [
              {
                  title: 'nav.dashboard',
                  href: dashboard(),
                  icon: LayoutDashboard,
              },
          ];

    const settingsHref =
        workspace && currentWorkspace?.canUpdate
            ? WorkspaceController.edit(workspace)
            : null;

    return (
        <Sidebar collapsible="icon">
            <SidebarHeader className="p-3">
                <div className="flex items-center justify-between gap-1">
                    <Link
                        href={dashboard()}
                        prefetch
                        className="flex min-w-0 flex-1 items-center gap-2 rounded-md px-1 py-1 outline-none group-data-[collapsible=icon]:hidden focus-visible:ring-2 focus-visible:ring-sidebar-ring"
                    >
                        <AppLogoIcon className="size-8 shrink-0" />
                        <span className="flex min-w-0 flex-col">
                            <span className="truncate font-display text-title-md">
                                {currentWorkspace?.name ?? name}
                            </span>
                            {currentWorkspace && (
                                <span className="truncate text-body-sm text-muted-foreground">
                                    {name}
                                </span>
                            )}
                        </span>
                    </Link>
                    <SidebarTrigger className="hidden size-8 shrink-0 text-muted-foreground md:inline-flex" />
                </div>
            </SidebarHeader>

            <SidebarContent className="gap-1">
                <NavMain items={items} />
                {workspace && workspaceNav && (
                    <NavProjects
                        workspace={workspace.workspace}
                        projects={workspaceNav.projects}
                        canCreate={workspaceNav.canCreateProject}
                    />
                )}
            </SidebarContent>

            <SidebarFooter className="border-t border-sidebar-border p-3">
                {settingsHref && (
                    <SidebarMenu>
                        <SidebarMenuItem>
                            <SidebarMenuButton
                                asChild
                                isActive={isCurrentUrl(settingsHref)}
                                tooltip={{
                                    children: t('workspace.settings'),
                                }}
                                className="text-muted-foreground hover:text-foreground"
                            >
                                <Link
                                    href={settingsHref}
                                    prefetch
                                    onClick={() =>
                                        isMobile && setOpenMobile(false)
                                    }
                                >
                                    <Settings />
                                    <span>{t('workspace.settings')}</span>
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    </SidebarMenu>
                )}
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
