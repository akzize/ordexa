import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    SidebarGroup,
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
import { groupContainsCurrent, isNavGroup } from '@/lib/navigation';
import type { NavEntry } from '@/types';

/** Entry titles are translation keys; `label` is already display text. */
export function NavMain({
    label,
    items,
}: {
    label?: string;
    items: NavEntry[];
}) {
    const { isCurrentUrl } = useCurrentUrl();
    const { isMobile, setOpenMobile, state, setOpen } = useSidebar();
    const { t } = useTranslation();

    // The mobile sidebar is a modal sheet; close it once a destination is chosen.
    const closeOnMobile = () => {
        if (isMobile) {
            setOpenMobile(false);
        }
    };

    return (
        <SidebarGroup className="py-0">
            {label && <SidebarGroupLabel>{label}</SidebarGroupLabel>}
            <SidebarMenu>
                {items.map((entry) => {
                    if (!isNavGroup(entry)) {
                        const current = isCurrentUrl(entry.href);

                        return (
                            <SidebarMenuItem key={entry.title}>
                                <SidebarMenuButton
                                    asChild
                                    isActive={current}
                                    tooltip={{ children: t(entry.title) }}
                                    className="text-muted-foreground hover:text-foreground"
                                >
                                    <Link
                                        href={entry.href}
                                        prefetch
                                        onClick={closeOnMobile}
                                        aria-current={
                                            current ? 'page' : undefined
                                        }
                                    >
                                        {entry.icon && <entry.icon />}
                                        <span>{t(entry.title)}</span>
                                    </Link>
                                </SidebarMenuButton>
                            </SidebarMenuItem>
                        );
                    }

                    return (
                        <Collapsible
                            key={entry.title}
                            asChild
                            defaultOpen={groupContainsCurrent(
                                entry,
                                isCurrentUrl,
                            )}
                            className="group/collapsible"
                        >
                            <SidebarMenuItem>
                                <CollapsibleTrigger asChild>
                                    <SidebarMenuButton
                                        tooltip={{ children: t(entry.title) }}
                                        onClick={() => {
                                            // Sub-items are hidden in the icon rail, so expand the sidebar first.
                                            if (
                                                !isMobile &&
                                                state === 'collapsed'
                                            ) {
                                                setOpen(true);
                                            }
                                        }}
                                    >
                                        {entry.icon && <entry.icon />}
                                        <span>{t(entry.title)}</span>
                                        <ChevronRight
                                            aria-hidden="true"
                                            className="ml-auto transition-transform group-data-[state=open]/collapsible:rotate-90"
                                        />
                                    </SidebarMenuButton>
                                </CollapsibleTrigger>
                                <CollapsibleContent>
                                    <SidebarMenuSub>
                                        {entry.items.map((item) => {
                                            const current = isCurrentUrl(
                                                item.href,
                                            );

                                            return (
                                                <SidebarMenuSubItem
                                                    key={item.title}
                                                >
                                                    <SidebarMenuSubButton
                                                        asChild
                                                        isActive={current}
                                                    >
                                                        <Link
                                                            href={item.href}
                                                            prefetch
                                                            onClick={
                                                                closeOnMobile
                                                            }
                                                            aria-current={
                                                                current
                                                                    ? 'page'
                                                                    : undefined
                                                            }
                                                        >
                                                            <span>
                                                                {t(item.title)}
                                                            </span>
                                                        </Link>
                                                    </SidebarMenuSubButton>
                                                </SidebarMenuSubItem>
                                            );
                                        })}
                                    </SidebarMenuSub>
                                </CollapsibleContent>
                            </SidebarMenuItem>
                        </Collapsible>
                    );
                })}
            </SidebarMenu>
        </SidebarGroup>
    );
}
