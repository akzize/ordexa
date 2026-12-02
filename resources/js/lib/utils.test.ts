import { describe, expect, it } from 'vite-plus/test';
import { cn } from '@/lib/utils';

describe('cn', () => {
    it('keeps a design-system font size next to a text colour', () => {
        expect(cn('text-label-sm', 'text-on-coral-container')).toBe(
            'text-label-sm text-on-coral-container',
        );
    });

    it('still lets a later font size win', () => {
        expect(cn('text-label-sm', 'text-title-lg')).toBe('text-title-lg');
    });
});
