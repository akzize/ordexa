import type { InertiaLinkProps } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';

export type BreadcrumbItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
};

/** `title` is a translation key. */
export type NavItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon | null;
    isActive?: boolean;
};

/** A collapsible sidebar entry whose children are links. `title` is a translation key. */
export type NavGroup = {
    title: string;
    icon?: LucideIcon | null;
    items: NavItem[];
};

export type NavEntry = NavItem | NavGroup;
