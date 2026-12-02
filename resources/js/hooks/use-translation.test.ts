import { describe, expect, it } from 'vite-plus/test';
import { translate } from '@/hooks/use-translation';

const strings = {
    greeting: 'Hello :name',
    count: ':count of :counts',
};

describe('translate', () => {
    it('returns the translated string', () => {
        expect(translate(strings, 'greeting', { name: 'Ada' })).toBe(
            'Hello Ada',
        );
    });

    it('falls back to the key so missing strings are visible', () => {
        expect(translate(strings, 'missing.key')).toBe('missing.key');
    });

    it('replaces longer placeholder names first', () => {
        expect(translate(strings, 'count', { count: 1, counts: 3 })).toBe(
            '1 of 3',
        );
    });
});
