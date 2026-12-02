import { Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import ProjectController from '@/actions/App/Modules/Project/Http/Controllers/ProjectController';
import WorkItemController from '@/actions/App/Modules/WorkItem/Http/Controllers/WorkItemController';
import ProjectIcon from '@/components/project-icon';
import {
    SidebarGroup,
    SidebarGroupAction,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSub,
    SidebarMenuSubButton,
    SidebarMenuSubItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useTranslation } from '@/hooks/use-translation';
import { buildTree, isWithinPath } from '@/lib/projects';
import type { NavProject } from '@/lib/projects';

/**
 * Workspace project tree. The project being viewed expands to its own pages
 * (overview, task list, board), as in the Playful Violet sidebar.
 */
export function NavProjects({
    workspace,
    projects,
    canCreate,
}: {
    workspace: number;
    projects: NavProject[];
    canCreate: boolean;
}) {
    const { t } = useTranslation();
    const { currentUrl } = useCurrentUrl();
    const { isMobile, setOpenMobile, state } = useSidebar();

    const closeOnMobile = () => {
        if (isMobile) {
            setOpenMobile(false);
        }
    };

    return (
        <SidebarGroup>
            <SidebarGroupLabel className="font-display text-label-sm tracking-wider uppercase">
                {t('projects.title')}
            </SidebarGroupLabel>
            {canCreate && (
                <SidebarGroupAction asChild title={t('projects.new')}>
                    <Link
                        href={`${ProjectController.index.url({ workspace })}?new=1`}
                        onClick={closeOnMobile}
                    >
                        <Plus />
                        <span className="sr-only">{t('projects.new')}</span>
                    </Link>
                </SidebarGroupAction>
            )}
            <SidebarMenu>
                {projects.length === 0 && (
                    <li className="px-2 py-1 text-body-sm text-muted-foreground group-data-[collapsible=icon]:hidden">
                        {t('projects.empty')}
                    </li>
                )}
                {buildTree(projects).map(({ project, depth }) => {
                    const route = { workspace, project: project.id };
                    const projectPath = ProjectController.show.url(route);
                    const inProject = isWithinPath(currentUrl, projectPath);
                    const pages = [
                        {
                            title: 'nav.overview',
                            href: projectPath,
                            current: currentUrl === projectPath,
                        },
                        {
                            title: 'tasks.title',
                            href: WorkItemController.index.url(route),
                            current: isWithinPath(
                                currentUrl,
                                WorkItemController.index.url(route),
                            ),
                        },
                        {
                            title: 'board.title',
                            href: WorkItemController.board.url(route),
                            current:
                                currentUrl ===
                                WorkItemController.board.url(route),
                        },
                    ];

                    return (
                        <SidebarMenuItem key={project.id}>
                            <SidebarMenuButton
                                asChild
                                // Sub-pages are hidden in the icon rail, so the project itself shows as current there.
                                isActive={inProject && state === 'collapsed'}
                                tooltip={{ children: project.name }}
                                className={
                                    inProject
                                        ? 'text-foreground'
                                        : 'text-muted-foreground hover:text-foreground'
                                }
                                style={
                                    depth > 0
                                        ? {
                                              paddingLeft: `${0.5 + depth * 0.75}rem`,
                                          }
                                        : undefined
                                }
                            >
                                <Link
                                    href={projectPath}
                                    prefetch
                                    onClick={closeOnMobile}
                                >
                                    <ProjectIcon
                                        icon={project.icon}
                                        color={project.color}
                                        className="size-5 rounded-sm [&>svg]:size-3"
                                    />
                                    <span>{project.name}</span>
                                </Link>
                            </SidebarMenuButton>
                            {inProject && (
                                <SidebarMenuSub>
                                    {pages.map((page) => (
                                        <SidebarMenuSubItem key={page.title}>
                                            <SidebarMenuSubButton
                                                asChild
                                                isActive={page.current}
                                                className="text-muted-foreground"
                                            >
                                                <Link
                                                    href={page.href}
                                                    prefetch
                                                    onClick={closeOnMobile}
                                                    aria-current={
                                                        page.current
                                                            ? 'page'
                                                            : undefined
                                                    }
                                                >
                                                    <span>{t(page.title)}</span>
                                                </Link>
                                            </SidebarMenuSubButton>
                                        </SidebarMenuSubItem>
                                    ))}
                                </SidebarMenuSub>
                            )}
                        </SidebarMenuItem>
                    );
                })}
            </SidebarMenu>
        </SidebarGroup>
    );
}
