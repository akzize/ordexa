import { describe, expect, it } from 'vite-plus/test';
import { groupItems, toQuery } from '@/lib/task-list-state';
import type { ListItem, ListState } from '@/lib/task-list-state';

const DEFAULT_COLUMNS = ['status', 'priority'];

const state: ListState = {
    view: 'table',
    type: null,
    status: [],
    priority: [],
    category: [],
    due: null,
    q: '',
    sort: 'position',
    dir: 'asc',
    group: 'none',
    columns: DEFAULT_COLUMNS,
};

const item = (id: number, statusId: number, priority: string): ListItem => ({
    id,
    parentId: null,
    type: 'task',
    severity: null,
    title: `Task ${id}`,
    status: { id: statusId, name: 'S', category: 'todo', color: 'slate' },
    priority,
    category: 'feature',
    dueDate: null,
    estimatedMinutes: null,
    completedAt: null,
    deletedAt: null,
    parentTitle: null,
    updatedAt: null,
});

describe('toQuery', () => {
    it('leaves defaults out of the URL', () => {
        expect(toQuery(state, {}, DEFAULT_COLUMNS)).toEqual({});
    });

    it('includes changed filters, sort and view', () => {
        expect(
            toQuery(
                state,
                {
                    priority: ['high'],
                    sort: 'title',
                    dir: 'desc',
                    view: 'list',
                },
                DEFAULT_COLUMNS,
            ),
        ).toEqual({
            priority: ['high'],
            sort: 'title',
            dir: 'desc',
            view: 'list',
        });
    });

    it('sends columns only when customised, including an empty selection', () => {
        expect(
            toQuery(state, { columns: ['status'] }, DEFAULT_COLUMNS),
        ).toEqual({ columns: ['status'] });
        expect(toQuery(state, { columns: [] }, DEFAULT_COLUMNS)).toEqual({
            columns: [''],
        });
    });
});

describe('groupItems', () => {
    it('returns one unnamed group when not grouping', () => {
        const items = [item(1, 1, 'low')];

        expect(groupItems(items, 'none')).toEqual([{ key: '', items }]);
    });

    it('groups consecutive rows by the chosen key', () => {
        const groups = groupItems(
            [item(1, 1, 'high'), item(2, 1, 'high'), item(3, 2, 'low')],
            'status',
        );

        expect(groups.map((group) => [group.key, group.items.length])).toEqual([
            ['1', 2],
            ['2', 1],
        ]);
    });
});
