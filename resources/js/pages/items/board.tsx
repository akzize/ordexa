import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowDown, ArrowLeft, ArrowRight, ArrowUp } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { DragEvent } from 'react';
import { toast } from 'sonner';
import ProjectController from '@/actions/App/Modules/Project/Http/Controllers/ProjectController';
import WorkItemController from '@/actions/App/Modules/WorkItem/Http/Controllers/WorkItemController';
import OptionTabs from '@/components/option-tabs';
import { useTranslation } from '@/hooks/use-translation';
import { afterIdAt, locate, moveCard, neighbourMove } from '@/lib/board';
import type { BoardCard, BoardColumn, Direction } from '@/lib/board';
import { BugMarker, SeverityBadge } from '@/components/bug-badges';
import { statusCategoryClasses } from '@/lib/tasks';
import { cn } from '@/lib/utils';

type Props = {
    project: { id: number; name: string };
    columns: BoardColumn[];
    canUpdate: boolean;
};

export default function Board({
    project,
    columns: serverColumns,
    canUpdate,
}: Props) {
    const { t, locale } = useTranslation();
    const { currentWorkspace } = usePage().props;
    const route = { workspace: currentWorkspace?.id ?? 0, project: project.id };

    // Optimistic copy of the board; replaced whenever the server sends fresh props.
    const [columns, setColumns] = useState(serverColumns);
    const [announcement, setAnnouncement] = useState('');
    const [dropTarget, setDropTarget] = useState<{
        statusId: number;
        index: number;
    } | null>(null);
    const dragged = useRef<number | null>(null);
    const pendingFocus = useRef<{
        cardId: number;
        direction: Direction;
    } | null>(null);

    useEffect(() => setColumns(serverColumns), [serverColumns]);

    // After a keyboard move the card re-renders elsewhere; keep focus on it.
    useEffect(() => {
        const pending = pendingFocus.current;

        if (!pending) {
            return;
        }

        pendingFocus.current = null;
        const card = document.querySelector<HTMLElement>(
            `[data-card="${pending.cardId}"]`,
        );
        const button = card?.querySelector<HTMLButtonElement>(
            `[data-move="${pending.direction}"]:not(:disabled)`,
        );
        (button ?? card?.querySelector<HTMLElement>('a'))?.focus();
    }, [columns]);

    const commit = (cardId: number, statusId: number, index: number) => {
        const previous = columns;
        const next = moveCard(columns, cardId, statusId, index);

        if (next === previous) {
            return;
        }

        const at = locate(next, cardId);
        const card = at ? next[at.column].items[at.index] : null;
        setColumns(next);

        let saved = false;
        router.patch(
            WorkItemController.move.url({ ...route, item: cardId }),
            {
                status_id: statusId,
                after_id: afterIdAt(next, statusId, cardId),
            },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    saved = true;
                },
                onFinish: () => {
                    if (!saved) {
                        // Rejected or failed: put the card back where the server has it.
                        setColumns(previous);
                        toast.error(t('board.move_failed'));
                        setAnnouncement(t('board.move_failed'));
                    } else if (card && at) {
                        setAnnouncement(
                            t('board.moved', {
                                title: card.title,
                                status: next[at.column].status.name,
                                position: at.index + 1,
                            }),
                        );
                    }
                },
            },
        );
    };

    const keyboardMove = (cardId: number, direction: Direction) => {
        const target = neighbourMove(columns, cardId, direction);

        if (target) {
            pendingFocus.current = { cardId, direction };
            commit(cardId, target.statusId, target.index);
        }
    };

    /** Index among the column's cards (excluding the dragged one) under the pointer. */
    const dropIndex = (event: DragEvent<HTMLElement>): number => {
        const cards = Array.from(
            event.currentTarget.querySelectorAll<HTMLElement>('[data-card]'),
        ).filter((element) => Number(element.dataset.card) !== dragged.current);

        return cards.filter((element) => {
            const box = element.getBoundingClientRect();

            return box.top + box.height / 2 < event.clientY;
        }).length;
    };

    return (
        <>
            <Head title={`${t('board.title')} · ${project.name}`} />
            <div className="flex min-w-0 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <Link
                            href={ProjectController.show(route)}
                            className="text-sm text-muted-foreground hover:underline"
                        >
                            {project.name}
                        </Link>
                        <h1 className="text-xl font-semibold">
                            {t('board.title')}
                        </h1>
                    </div>
                    <OptionTabs
                        label={t('tasks.view_label')}
                        value="board"
                        onChange={(view) =>
                            view !== 'board' &&
                            router.get(
                                WorkItemController.index.url(route),
                                view === 'table' ? {} : { view },
                            )
                        }
                        options={[
                            { value: 'table', label: t('tasks.view.table') },
                            { value: 'list', label: t('tasks.view.list') },
                            { value: 'board', label: t('tasks.view.board') },
                        ]}
                    />
                </div>

                {canUpdate && (
                    <p className="text-sm text-muted-foreground">
                        {t('board.instructions')}
                    </p>
                )}

                <p className="sr-only" aria-live="polite" role="status">
                    {announcement}
                </p>

                <div className="flex gap-4 overflow-x-auto pb-2">
                    {columns.map((column, columnIndex) => (
                        <section
                            key={column.status.id}
                            aria-labelledby={`column-${column.status.id}`}
                            className={cn(
                                'flex w-72 shrink-0 flex-col gap-2 rounded-lg bg-muted/40 p-2',
                                dropTarget?.statusId === column.status.id &&
                                    'ring-2 ring-ring',
                            )}
                            onDragOver={(event) => {
                                if (!canUpdate || dragged.current === null) {
                                    return;
                                }

                                event.preventDefault();
                                setDropTarget({
                                    statusId: column.status.id,
                                    index: dropIndex(event),
                                });
                            }}
                            onDragLeave={(event) => {
                                if (
                                    !event.currentTarget.contains(
                                        event.relatedTarget as Node,
                                    )
                                ) {
                                    setDropTarget(null);
                                }
                            }}
                            onDrop={(event) => {
                                event.preventDefault();
                                const cardId = dragged.current;
                                setDropTarget(null);

                                if (cardId !== null) {
                                    commit(
                                        cardId,
                                        column.status.id,
                                        dropIndex(event),
                                    );
                                }
                            }}
                        >
                            <h2
                                id={`column-${column.status.id}`}
                                className="flex items-center justify-between px-1 text-sm font-medium"
                            >
                                <span
                                    className={cn(
                                        'rounded px-2 py-0.5',
                                        statusCategoryClasses[
                                            column.status.category
                                        ],
                                    )}
                                >
                                    {column.status.name}
                                </span>
                                <span className="text-muted-foreground tabular-nums">
                                    {column.items.length}
                                </span>
                            </h2>

                            {column.items.length === 0 ? (
                                <p className="px-1 py-4 text-center text-xs text-muted-foreground">
                                    {t('board.empty_column')}
                                </p>
                            ) : (
                                <ol className="flex flex-col gap-2">
                                    {column.items.map((card, index) => (
                                        <Card
                                            key={card.id}
                                            card={card}
                                            route={route}
                                            locale={locale}
                                            canUpdate={canUpdate}
                                            showDropLine={
                                                dropTarget?.statusId ===
                                                    column.status.id &&
                                                dropTarget.index === index &&
                                                dragged.current !== card.id
                                            }
                                            neighbours={{
                                                left: columns[columnIndex - 1]
                                                    ?.status.name,
                                                right: columns[columnIndex + 1]
                                                    ?.status.name,
                                                up: index > 0,
                                                down:
                                                    index <
                                                    column.items.length - 1,
                                            }}
                                            onDragStart={() => {
                                                dragged.current = card.id;
                                            }}
                                            onDragEnd={() => {
                                                dragged.current = null;
                                                setDropTarget(null);
                                            }}
                                            onMove={(direction) =>
                                                keyboardMove(card.id, direction)
                                            }
                                        />
                                    ))}
                                </ol>
                            )}
                        </section>
                    ))}
                </div>
            </div>
        </>
    );
}

function Card({
    card,
    route,
    locale,
    canUpdate,
    showDropLine,
    neighbours,
    onDragStart,
    onDragEnd,
    onMove,
}: {
    card: BoardCard;
    route: { workspace: number; project: number };
    locale: string;
    canUpdate: boolean;
    showDropLine: boolean;
    neighbours: { left?: string; right?: string; up: boolean; down: boolean };
    onDragStart: () => void;
    onDragEnd: () => void;
    onMove: (direction: Direction) => void;
}) {
    const { t } = useTranslation();

    const buttons: {
        direction: Direction;
        icon: typeof ArrowUp;
        label: string;
        enabled: boolean;
    }[] = [
        {
            direction: 'left',
            icon: ArrowLeft,
            label: t('board.move_to', {
                title: card.title,
                status: neighbours.left ?? '',
            }),
            enabled: !!neighbours.left,
        },
        {
            direction: 'up',
            icon: ArrowUp,
            label: t('board.move_up', { title: card.title }),
            enabled: neighbours.up,
        },
        {
            direction: 'down',
            icon: ArrowDown,
            label: t('board.move_down', { title: card.title }),
            enabled: neighbours.down,
        },
        {
            direction: 'right',
            icon: ArrowRight,
            label: t('board.move_to', {
                title: card.title,
                status: neighbours.right ?? '',
            }),
            enabled: !!neighbours.right,
        },
    ];

    return (
        <li
            data-card={card.id}
            draggable={canUpdate}
            onDragStart={(event) => {
                event.dataTransfer.effectAllowed = 'move';
                event.dataTransfer.setData('text/plain', String(card.id));
                onDragStart();
            }}
            onDragEnd={onDragEnd}
            className={cn(
                'rounded-md border bg-background p-2 shadow-xs',
                canUpdate && 'cursor-grab active:cursor-grabbing',
                showDropLine && 'border-t-2 border-t-primary',
            )}
        >
            <Link
                href={WorkItemController.show({ ...route, item: card.id })}
                className={cn(
                    'block text-sm font-medium hover:underline',
                    card.status.category === 'done' &&
                        'text-muted-foreground line-through',
                )}
            >
                {card.type === 'bug' && (
                    <BugMarker className="mr-1 align-[-2px]" />
                )}
                {card.title}
            </Link>
            {card.severity && (
                <SeverityBadge severity={card.severity} className="mt-1" />
            )}
            <p className="mt-1 text-xs text-muted-foreground">
                {[
                    t(`tasks.priority.${card.priority}`),
                    card.dueDate &&
                        new Date(`${card.dueDate}T00:00:00`).toLocaleDateString(
                            locale,
                        ),
                    card.parentTitle,
                ]
                    .filter(Boolean)
                    .join(' · ')}
            </p>

            {canUpdate && (
                <div className="mt-2 flex gap-1">
                    {buttons.map(
                        ({ direction, icon: Icon, label, enabled }) => (
                            <button
                                key={direction}
                                type="button"
                                data-move={direction}
                                disabled={!enabled}
                                aria-label={label}
                                title={label}
                                onClick={() => onMove(direction)}
                                className="rounded p-1 text-muted-foreground hover:bg-muted hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:opacity-30"
                            >
                                <Icon className="size-3.5" aria-hidden="true" />
                            </button>
                        ),
                    )}
                </div>
            )}
        </li>
    );
}

Board.layout = {
    breadcrumbs: [{ title: 'board.title', href: '' }],
};
