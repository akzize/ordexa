import { Link, usePage } from '@inertiajs/react';
import { Moon, Plus, Rows2, Rows4, Sun } from 'lucide-react';
import ProjectController from '@/actions/App/Modules/Project/Http/Controllers/ProjectController';
import AppLogoIcon from '@/components/app-logo-icon';
import { Breadcrumbs } from '@/components/breadcrumbs';
import DensityTabs from '@/components/density-tabs';
import { Button } from '@/components/ui/button';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { useAppearance } from '@/hooks/use-appearance';
import { useDensity } from '@/hooks/use-density';
import { useHydrated } from '@/hooks/use-hydrated';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

/**
 * Top utility bar: breadcrumbs (or the brand on small screens), density and theme
 * switches, and the primary "New project" action when the user may create one.
 */
export function AppSidebarHeader({
    breadcrumbs = [],
}: {
    breadcrumbs?: BreadcrumbItemType[];
}) {
    const { currentWorkspace, workspaceNav, name } = usePage().props;
    const { t } = useTranslation();

    return (
        <header className="sticky top-0 z-20 flex h-14 shrink-0 items-center justify-between gap-3 border-b border-border bg-card px-4 md:px-6">
            <div className="flex min-w-0 items-center gap-2">
                <SidebarTrigger className="size-9 bg-muted md:hidden" />
                <Link
                    href={dashboard()}
                    className="flex items-center gap-2 rounded-md md:hidden"
                >
                    <AppLogoIcon className="size-7" />
                    <span className="font-display text-title-lg">{name}</span>
                </Link>
                <div className="hidden min-w-0 md:block">
                    <Breadcrumbs breadcrumbs={breadcrumbs} />
                </div>
            </div>

            <div className="flex items-center gap-2 lg:gap-3">
                <DensityTabs size="sm" className="hidden lg:inline-flex" />
                <DensityToggle className="lg:hidden" />
                <ThemeToggle />
                {currentWorkspace && workspaceNav?.canCreateProject && (
                    <Button asChild size="sm">
                        <Link
                            href={`${ProjectController.index.url({ workspace: currentWorkspace.id })}?new=1`}
                        >
                            <Plus aria-hidden="true" />
                            <span className="sr-only sm:not-sr-only">
                                {t('projects.new')}
                            </span>
                        </Link>
                    </Button>
                )}
            </div>
        </header>
    );
}

/** One-click light/dark switch; "system" stays available in appearance settings. */
function ThemeToggle() {
    const { resolvedAppearance, updateAppearance } = useAppearance();
    const { t } = useTranslation();
    // The server cannot see prefers-color-scheme, so resolve the theme only after hydration.
    const hydrated = useHydrated();
    const next = hydrated && resolvedAppearance === 'dark' ? 'light' : 'dark';
    const Icon = next === 'dark' ? Moon : Sun;
    const label = t('appearance.switch_to', {
        mode: t(`appearance.${next}`),
    });

    return (
        <Button
            variant="outline"
            size="sm"
            onClick={() => updateAppearance(next)}
            aria-label={label}
            title={label}
            className="text-muted-foreground hover:text-foreground max-lg:size-8 max-lg:px-0"
        >
            <Icon aria-hidden="true" />
            <span aria-hidden="true" className="hidden lg:inline">
                {t(`appearance.${next}`)}
            </span>
        </Button>
    );
}

/** Compact icon version of the density switch for small screens. */
function DensityToggle({ className }: { className?: string }) {
    const { density, updateDensity } = useDensity();
    const { t } = useTranslation();
    const compact = density === 'compact';
    const Icon = compact ? Rows4 : Rows2;

    return (
        <Button
            variant="outline"
            size="icon"
            aria-pressed={compact}
            aria-label={t('density.compact')}
            title={t('density.compact')}
            onClick={() => updateDensity(compact ? 'comfortable' : 'compact')}
            className={cn(
                'size-8 text-muted-foreground hover:text-foreground',
                className,
            )}
        >
            <Icon aria-hidden="true" />
        </Button>
    );
}
