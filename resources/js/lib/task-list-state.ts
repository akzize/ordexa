import type { TaskSummary } from '@/lib/tasks';

/** Mirrors WorkItemListQuery::normalize(). */
export type ListState = {
    view: 'table' | 'list';
    type: 'task' | 'bug' | null;
    status: number[];
    priority: string[];
    category: string[];
    due: string | null;
    q: string;
    sort: string;
    dir: 'asc' | 'desc';
    group: 'none' | 'status' | 'priority' | 'category';
    columns: string[];
};

export type ListItem = TaskSummary & {
    parentTitle: string | null;
    updatedAt: string | null;
};

const DEFAULTS: Omit<ListState, 'columns'> & { columns: string | null } = {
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
    columns: null,
};

/**
 * Query parameters for a state change. Defaults are left out so URLs stay short;
 * columns are sent only once customised. Changing anything but the page resets
 * pagination, since the page number would no longer mean the same rows.
 */
export function toQuery(
    state: ListState,
    changes: Partial<ListState>,
    defaultColumns: string[],
): Record<string, string | string[]> {
    const next = { ...state, ...changes };
    const query: Record<string, string | string[]> = {};

    for (const key of Object.keys(DEFAULTS) as (keyof ListState)[]) {
        const value = next[key];

        if (key === 'columns') {
            const columns = value as string[];
            const isDefault =
                columns.length === defaultColumns.length &&
                columns.every((column) => defaultColumns.includes(column));

            if (!isDefault) {
                query.columns = columns.length > 0 ? columns : [''];
            }

            continue;
        }

        if (Array.isArray(value)) {
            if (value.length > 0) {
                query[key] = value.map(String);
            }
        } else if (value !== null && value !== '' && value !== DEFAULTS[key]) {
            query[key] = String(value);
        }
    }

    return query;
}

/**
 * Splits rows into consecutive groups. The server already orders by the group
 * key, so consecutive runs are the groups.
 */
export function groupItems(
    items: ListItem[],
    group: ListState['group'],
): { key: string; items: ListItem[] }[] {
    if (group === 'none') {
        return [{ key: '', items }];
    }

    const keyOf = (item: ListItem): string =>
        group === 'status' ? String(item.status.id) : item[group];

    const groups: { key: string; items: ListItem[] }[] = [];

    for (const item of items) {
        const key = keyOf(item);
        const last = groups.at(-1);

        if (last && last.key === key) {
            last.items.push(item);
        } else {
            groups.push({ key, items: [item] });
        }
    }

    return groups;
}
