import { describe, expect, it } from 'vite-plus/test';
import { groupContainsCurrent, isNavGroup } from '@/lib/navigation';
import type { NavGroup, NavItem } from '@/types';

const overview: NavItem = { title: 'nav.overview', href: '/w/1' };
const settings: NavItem = {
    title: 'workspace.settings',
    href: '/w/1/settings',
};
const group: NavGroup = { title: 'nav.workspace', items: [overview, settings] };

describe('isNavGroup', () => {
    it('distinguishes groups from links', () => {
        expect(isNavGroup(group)).toBe(true);
        expect(isNavGroup(overview)).toBe(false);
    });
});

describe('groupContainsCurrent', () => {
    it('is true when any child is the current page', () => {
        expect(
            groupContainsCurrent(group, (href) => href === '/w/1/settings'),
        ).toBe(true);
    });

    it('is false when no child is the current page', () => {
        expect(groupContainsCurrent(group, (href) => href === '/w/2')).toBe(
            false,
        );
    });
});
