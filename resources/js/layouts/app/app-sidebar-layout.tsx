import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import { MobileBottomNav } from '@/components/mobile-bottom-nav';
import { useTranslation } from '@/hooks/use-translation';
import type { AppLayoutProps } from '@/types';

export default function AppSidebarLayout({
    children,
    breadcrumbs = [],
}: AppLayoutProps) {
    const { t } = useTranslation();

    return (
        <AppShell variant="sidebar">
            {/* First focusable element: lets keyboard users bypass the sidebar and header. */}
            <a
                href="#main-content"
                className="sr-only rounded-md bg-background px-3 py-2 text-sm font-medium ring-2 ring-ring focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50"
            >
                {t('nav.skip_to_content')}
            </a>
            <AppSidebar />
            <AppContent variant="sidebar" className="min-w-0 overflow-x-clip">
                <AppSidebarHeader breadcrumbs={breadcrumbs} />
                {/* Bottom padding keeps content clear of the mobile bottom navigation. */}
                <div
                    id="main-content"
                    tabIndex={-1}
                    className="flex flex-1 flex-col pb-20 outline-none md:pb-0"
                >
                    {children}
                </div>
                <MobileBottomNav />
            </AppContent>
        </AppShell>
    );
}
