import type { NavEntry, NavGroup, NavItem } from '@/types';

export function isNavGroup(entry: NavEntry): entry is NavGroup {
    return 'items' in entry;
}

/** A group starts expanded when it contains the current page, so the active link is visible. */
export function groupContainsCurrent(
    group: NavGroup,
    isCurrentUrl: (href: NavItem['href']) => boolean,
): boolean {
    return group.items.some((item) => isCurrentUrl(item.href));
}
