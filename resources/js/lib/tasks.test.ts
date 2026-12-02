import { describe, expect, it } from 'vite-plus/test';
import { formatHistoryValue } from '@/lib/tasks';

const t = (key: string) => `[${key}]`;
const formatDate = (date: string) => `date:${date}`;

describe('formatHistoryValue', () => {
    it('shows status and parent snapshots by name', () => {
        expect(
            formatHistoryValue(
                'status_id',
                { id: 1, name: 'Done' },
                t,
                formatDate,
            ),
        ).toBe('Done');
        expect(
            formatHistoryValue(
                'parent_id',
                { id: 2, title: 'Root' },
                t,
                formatDate,
            ),
        ).toBe('Root');
    });

    it('translates enum values and formats dates and estimates', () => {
        expect(formatHistoryValue('priority', 'high', t, formatDate)).toBe(
            '[tasks.priority.high]',
        );
        expect(formatHistoryValue('due_at', '2026-12-24', t, formatDate)).toBe(
            'date:2026-12-24',
        );
        expect(formatHistoryValue('estimated_minutes', 90, t, formatDate)).toBe(
            '90 min',
        );
    });

    it('shows empty values explicitly', () => {
        expect(formatHistoryValue('due_at', null, t, formatDate)).toBe(
            '[tasks.empty_value]',
        );
    });
});
