import { describe, expect, it } from 'vite-plus/test';
import {
    dueState,
    greetingKey,
    pluralKey,
    relativeTime,
} from '@/lib/dashboard';
import { isWithinPath } from '@/lib/projects';

describe('greetingKey', () => {
    it.each([
        [4, 'evening'],
        [5, 'morning'],
        [11, 'morning'],
        [12, 'afternoon'],
        [17, 'afternoon'],
        [18, 'evening'],
        [23, 'evening'],
    ])('hour %i greets with %s', (hour, part) => {
        expect(greetingKey(hour)).toBe(`dashboard.greeting.${part}`);
    });
});

describe('dueState', () => {
    // Late evening, so a UTC-based comparison would already be on the next day.
    const now = new Date(2026, 11, 2, 23, 30);

    it.each([
        ['2026-11-30', 'overdue'],
        ['2026-12-01', 'overdue'],
        ['2026-12-02', 'today'],
        ['2026-12-03', 'tomorrow'],
        ['2026-12-10', 'upcoming'],
    ])('%s is %s', (date, state) => {
        expect(dueState(date, now)).toBe(state);
    });
});

describe('pluralKey', () => {
    it('follows each locale’s plural rules', () => {
        expect(pluralKey('en', 'k', 0)).toBe('k_other');
        expect(pluralKey('en', 'k', 1)).toBe('k_one');
        expect(pluralKey('en', 'k', 2)).toBe('k_other');
        expect(pluralKey('fr', 'k', 0)).toBe('k_one');
        expect(pluralKey('fr', 'k', 1)).toBe('k_one');
        expect(pluralKey('fr', 'k', 2)).toBe('k_other');
    });
});

describe('relativeTime', () => {
    const now = new Date('2026-12-02T12:00:00Z');

    it('picks the largest sensible unit', () => {
        expect(relativeTime('2026-12-02T11:59:30Z', now, 'en')).toBe('now');
        expect(relativeTime('2026-12-02T11:55:00Z', now, 'en')).toBe(
            '5 minutes ago',
        );
        expect(relativeTime('2026-12-02T09:00:00Z', now, 'en')).toBe(
            '3 hours ago',
        );
        expect(relativeTime('2026-12-01T12:00:00Z', now, 'en')).toBe(
            'yesterday',
        );
    });

    it('falls back to a date after a month', () => {
        expect(relativeTime('2026-10-01T12:00:00Z', now, 'en')).toBe(
            new Date('2026-10-01T12:00:00Z').toLocaleDateString('en'),
        );
    });
});

describe('isWithinPath', () => {
    it('matches the page and its sub-pages on segment boundaries', () => {
        expect(isWithinPath('/w/1/projects/1', '/w/1/projects/1')).toBe(true);
        expect(isWithinPath('/w/1/projects/1/items', '/w/1/projects/1')).toBe(
            true,
        );
        expect(isWithinPath('/w/1/projects/12', '/w/1/projects/1')).toBe(false);
    });
});
