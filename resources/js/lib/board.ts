import type { StatusSummary, TaskSummary } from '@/lib/tasks';

export type BoardCard = TaskSummary & { parentTitle: string | null };
export type BoardColumn = { status: StatusSummary; items: BoardCard[] };
export type Direction = 'left' | 'right' | 'up' | 'down';

export function locate(
    columns: BoardColumn[],
    cardId: number,
): { column: number; index: number } | null {
    for (const [column, { items }] of columns.entries()) {
        const index = items.findIndex((card) => card.id === cardId);

        if (index !== -1) {
            return { column, index };
        }
    }

    return null;
}

/**
 * Moves a card to `index` of the target column (counted without the card itself).
 * Returns the same array when nothing would change, so callers can skip the request.
 */
export function moveCard(
    columns: BoardColumn[],
    cardId: number,
    statusId: number,
    index: number,
): BoardColumn[] {
    const from = locate(columns, cardId);
    const target = columns.findIndex((column) => column.status.id === statusId);

    if (from === null || target === -1) {
        return columns;
    }

    const card = columns[from.column].items[from.index];
    const without = columns.map((column) => ({
        ...column,
        items: column.items.filter((item) => item.id !== cardId),
    }));
    const clamped = Math.max(0, Math.min(index, without[target].items.length));

    if (from.column === target && from.index === clamped) {
        return columns;
    }

    without[target].items.splice(clamped, 0, {
        ...card,
        status: columns[target].status,
    });

    return without;
}

/** The card the moved card follows (null = top), as the move endpoint expects. */
export function afterIdAt(
    columns: BoardColumn[],
    statusId: number,
    cardId: number,
): number | null {
    const column = columns.find((c) => c.status.id === statusId);
    const index = column?.items.findIndex((card) => card.id === cardId) ?? -1;

    return column && index > 0 ? column.items[index - 1].id : null;
}

/**
 * Keyboard moves: left/right go to the neighbouring column, keeping the vertical
 * position where possible; up/down move within the column. Null at the edges.
 */
export function neighbourMove(
    columns: BoardColumn[],
    cardId: number,
    direction: Direction,
): { statusId: number; index: number } | null {
    const at = locate(columns, cardId);

    if (at === null) {
        return null;
    }

    if (direction === 'up' || direction === 'down') {
        const index = at.index + (direction === 'up' ? -1 : 1);
        const size = columns[at.column].items.length;

        return index < 0 || index >= size
            ? null
            : { statusId: columns[at.column].status.id, index };
    }

    const column = at.column + (direction === 'left' ? -1 : 1);

    return column < 0 || column >= columns.length
        ? null
        : {
              statusId: columns[column].status.id,
              index: Math.min(at.index, columns[column].items.length),
          };
}
