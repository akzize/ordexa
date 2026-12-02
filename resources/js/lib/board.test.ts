import { describe, expect, it } from 'vite-plus/test';
import { afterIdAt, moveCard, neighbourMove } from '@/lib/board';
import type { BoardCard, BoardColumn } from '@/lib/board';
import type { StatusSummary } from '@/lib/tasks';

const status = (id: number): StatusSummary => ({
    id,
    name: `S${id}`,
    category: 'todo',
    color: 'slate',
});

const card = (id: number, statusId: number): BoardCard => ({
    id,
    parentId: null,
    type: 'task',
    severity: null,
    title: `Card ${id}`,
    status: status(statusId),
    priority: 'medium',
    category: 'feature',
    dueDate: null,
    estimatedMinutes: null,
    completedAt: null,
    deletedAt: null,
    parentTitle: null,
});

const board = (): BoardColumn[] => [
    { status: status(1), items: [card(1, 1), card(2, 1), card(3, 1)] },
    { status: status(2), items: [card(4, 2)] },
];

const ids = (columns: BoardColumn[]) =>
    columns.map((column) => column.items.map((item) => item.id));

describe('moveCard', () => {
    it('moves within a column', () => {
        expect(ids(moveCard(board(), 1, 1, 2))).toEqual([[2, 3, 1], [4]]);
    });

    it('moves to another column and takes its status', () => {
        const next = moveCard(board(), 2, 2, 0);

        expect(ids(next)).toEqual([
            [1, 3],
            [2, 4],
        ]);
        expect(next[1].items[0].status.id).toBe(2);
    });

    it('returns the same board for a no-op move', () => {
        const columns = board();

        expect(moveCard(columns, 2, 1, 1)).toBe(columns);
    });

    it('does not mutate the original board', () => {
        const columns = board();
        moveCard(columns, 1, 2, 0);

        expect(ids(columns)).toEqual([[1, 2, 3], [4]]);
    });
});

describe('afterIdAt', () => {
    it('gives the preceding card, or null at the top', () => {
        const columns = board();

        expect(afterIdAt(columns, 1, 3)).toBe(2);
        expect(afterIdAt(columns, 1, 1)).toBeNull();
    });
});

describe('neighbourMove', () => {
    it('moves up and down within the column, stopping at the edges', () => {
        expect(neighbourMove(board(), 2, 'up')).toEqual({
            statusId: 1,
            index: 0,
        });
        expect(neighbourMove(board(), 1, 'up')).toBeNull();
        expect(neighbourMove(board(), 3, 'down')).toBeNull();
    });

    it('moves to neighbouring columns, keeping the row where possible', () => {
        expect(neighbourMove(board(), 3, 'right')).toEqual({
            statusId: 2,
            index: 1,
        });
        expect(neighbourMove(board(), 4, 'right')).toBeNull();
        expect(neighbourMove(board(), 4, 'left')).toEqual({
            statusId: 1,
            index: 0,
        });
    });
});
