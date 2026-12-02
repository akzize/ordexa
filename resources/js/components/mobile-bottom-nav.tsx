import { Link, usePage } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import { FolderKanban, LayoutDashboard, Menu, UserCog } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import ProjectController from '@/actions/App/Modules/Project/Http/Controllers/ProjectController';
import WorkspaceController from '@/actions/App/Modules/Workspace/Http/Controllers/WorkspaceController';
import { useSidebar } from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useTranslation } from '@/hooks/use-translation';
import { isWithinPath } from '@/lib/projects';
import { cn, toUrl } from '@/lib/utils';
import { dashboard } from '@/routes';
import { edit as profile } from '@/routes/profile';

type Destination = {
    label: string;
    icon: LucideIcon;
    href: NonNullable<InertiaLinkProps['href']>;
    current: boolean;
};

const itemClass =
    'flex min-w-16 flex-col items-center gap-0.5 rounded-md px-2 py-1 font-display text-label-sm outline-none focus-visible:ring-2 focus-visible:ring-ring';

/**
 * Bottom navigation below the md breakpoint (spec: Layout and spacing). Command,
 * inbox and my-tasks slots join with M14, M15 and a cross-project task view.
 */
export function MobileBottomNav() {
    const { currentWorkspace } = usePage().props;
    const { currentUrl } = useCurrentUrl();
    const { setOpenMobile } = useSidebar();
    const { t } = useTranslation();

    const workspace = currentWorkspace
        ? { workspace: currentWorkspace.id }
        : null;
    const home = workspace ? WorkspaceController.show(workspace) : dashboard();
    const settingsPath = toUrl(profile()).replace(/\/profile$/, '');

    const destinations: Destination[] = [
        {
            label: t('nav.home'),
            icon: LayoutDashboard,
            href: home,
            current: currentUrl === toUrl(home),
        },
        ...(workspace
            ? [
                  {
                      label: t('projects.title'),
                      icon: FolderKanban,
                      href: ProjectController.index(workspace),
                      current: isWithinPath(
                          currentUrl,
                          ProjectController.index.url(workspace),
                      ),
                  },
              ]
            : []),
        {
            label: t('common.settings'),
            icon: UserCog,
            href: profile(),
            current: isWithinPath(currentUrl, settingsPath),
        },
    ];

    return (
        <nav
            aria-label={t('nav.mobile')}
            className="fixed inset-x-0 bottom-0 z-30 flex items-center justify-around border-t border-border bg-card px-3 pt-1 pb-[max(0.25rem,env(safe-area-inset-bottom))] md:hidden"
        >
            {destinations.map((destination) => (
                <Link
                    key={destination.label}
                    href={destination.href}
                    prefetch
                    aria-current={destination.current ? 'page' : undefined}
                    className={cn(
                        itemClass,
                        destination.current
                            ? 'text-primary'
                            : 'text-muted-foreground hover:text-foreground',
                    )}
                >
                    <destination.icon className="size-5" aria-hidden="true" />
                    {destination.label}
                </Link>
            ))}
            <button
                type="button"
                onClick={() => setOpenMobile(true)}
                className={cn(
                    itemClass,
                    'text-muted-foreground hover:text-foreground',
                )}
            >
                <Menu className="size-5" aria-hidden="true" />
                {t('nav.more')}
            </button>
        </nav>
    );
}
