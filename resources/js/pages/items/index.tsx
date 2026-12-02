import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Columns3 } from 'lucide-react';
import type { FormEvent } from 'react';
import ProjectController from '@/actions/App/Modules/Project/Http/Controllers/ProjectController';
import WorkItemController from '@/actions/App/Modules/WorkItem/Http/Controllers/WorkItemController';
import { NativeSelect } from '@/components/native-select';
import OptionTabs from '@/components/option-tabs';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuLabel,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { useTranslation } from '@/hooks/use-translation';
import { groupItems, toQuery } from '@/lib/task-list-state';
import type { ListItem, ListState } from '@/lib/task-list-state';
import { BugMarker, SeverityBadge } from '@/components/bug-badges';
import { DATE_ONLY, LocalTime } from '@/components/local-time';
import { statusCategoryClasses } from '@/lib/tasks';
import type { StatusSummary } from '@/lib/tasks';
import { cn } from '@/lib/utils';

type Props = {
    project: { id: number; name: string };
    state: ListState;
    items: {
        data: ListItem[];
        total: number;
        currentPage: number;
        lastPage: number;
        prevUrl: string | null;
        nextUrl: string | null;
    };
    statuses: StatusSummary[];
    priorities: string[];
    categories: string[];
    options: {
        sorts: string[];
        groups: ListState['group'][];
        due: string[];
        types: NonNullable<ListState['type']>[];
        columns: string[];
        defaultColumns: string[];
    };
    canUpdate: boolean;
    canCreate: boolean;
};

/** Columns whose header sorts the table, mapped to their sort key. */
const SORTABLE: Record<string, string> = {
    title: 'title',
    status: 'status',
    priority: 'priority',
    due: 'due',
    updated: 'updated',
};

export default function ItemsIndex(props: Props) {
    const { project, state, items, statuses, priorities, categories, options } =
        props;
    const { t, locale } = useTranslation();
    const { currentWorkspace } = usePage().props;
    const projectRoute = {
        workspace: currentWorkspace?.id ?? 0,
        project: project.id,
    };

    const navigate = (changes: Partial<ListState>) =>
        router.get(
            WorkItemController.index.url(projectRoute),
            toQuery(state, changes, options.defaultColumns),
            { preserveState: true, preserveScroll: true, replace: true },
        );

    const groupLabel = (key: string): string => {
        switch (state.group) {
            case 'status':
                return (
                    statuses.find((status) => String(status.id) === key)
                        ?.name ?? key
                );
            case 'priority':
                return t(`tasks.priority.${key}`);
            case 'category':
                return t(`tasks.category.${key}`);
            default:
                return '';
        }
    };

    const submitSearch = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const value = new FormData(event.currentTarget).get('q');
        navigate({ q: typeof value === 'string' ? value : '' });
    };

    const hasFilters =
        state.type !== null ||
        state.status.length > 0 ||
        state.priority.length > 0 ||
        state.category.length > 0 ||
        state.due !== null ||
        state.q !== '';

    const heading = state.type === 'bug' ? 'bugs.title' : 'tasks.title';
    const groups = groupItems(items.data, state.group);
    const columns = state.columns;

    return (
        <>
            <Head title={`${t(heading)} · ${project.name}`} />
            <div className="flex flex-col gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <Link
                            href={ProjectController.show(projectRoute)}
                            className="text-sm text-muted-foreground hover:underline"
                        >
                            {project.name}
                        </Link>
                        <h1 className="text-xl font-semibold">{t(heading)}</h1>
                    </div>
                    <OptionTabs
                        label={t('tasks.view_label')}
                        value={state.view as ListState['view'] | 'board'}
                        onChange={(view) =>
                            view === 'board'
                                ? router.get(
                                      WorkItemController.board.url(
                                          projectRoute,
                                      ),
                                  )
                                : navigate({ view })
                        }
                        options={[
                            { value: 'table', label: t('tasks.view.table') },
                            { value: 'list', label: t('tasks.view.list') },
                            { value: 'board', label: t('tasks.view.board') },
                        ]}
                    />
                </div>

                <div className="flex flex-wrap items-end gap-2">
                    <form
                        role="search"
                        onSubmit={submitSearch}
                        className="flex gap-2"
                        key={state.q}
                    >
                        <Input
                            name="q"
                            type="search"
                            defaultValue={state.q}
                            placeholder={t('tasks.search')}
                            aria-label={t('tasks.search')}
                            maxLength={100}
                            className="w-48"
                        />
                    </form>

                    <Filter
                        label={t('tasks.filter.type')}
                        value={state.type ?? ''}
                        onChange={(value) =>
                            navigate({
                                type: (value || null) as ListState['type'],
                            })
                        }
                        options={options.types.map((value) => [
                            value,
                            t(`tasks.type.${value}`),
                        ])}
                    />
                    <Filter
                        label={t('tasks.status')}
                        value={String(state.status[0] ?? '')}
                        onChange={(value) =>
                            navigate({ status: value ? [Number(value)] : [] })
                        }
                        options={statuses.map((status) => [
                            String(status.id),
                            status.name,
                        ])}
                    />
                    <Filter
                        label={t('tasks.priority')}
                        value={state.priority[0] ?? ''}
                        onChange={(value) =>
                            navigate({ priority: value ? [value] : [] })
                        }
                        options={priorities.map((value) => [
                            value,
                            t(`tasks.priority.${value}`),
                        ])}
                    />
                    <Filter
                        label={t('tasks.category')}
                        value={state.category[0] ?? ''}
                        onChange={(value) =>
                            navigate({ category: value ? [value] : [] })
                        }
                        options={categories.map((value) => [
                            value,
                            t(`tasks.category.${value}`),
                        ])}
                    />
                    <Filter
                        label={t('tasks.filter.due')}
                        value={state.due ?? ''}
                        onChange={(value) => navigate({ due: value || null })}
                        options={options.due.map((value) => [
                            value,
                            t(`tasks.due.${value}`),
                        ])}
                    />

                    {hasFilters && (
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={() =>
                                navigate({
                                    type: null,
                                    status: [],
                                    priority: [],
                                    category: [],
                                    due: null,
                                    q: '',
                                })
                            }
                        >
                            {t('tasks.clear_filters')}
                        </Button>
                    )}

                    <div className="ml-auto flex flex-wrap items-end gap-2">
                        <Filter
                            label={t('tasks.group')}
                            value={state.group}
                            allowAll={false}
                            onChange={(value) =>
                                navigate({ group: value as ListState['group'] })
                            }
                            options={options.groups.map((value) => [
                                value,
                                t(`tasks.group.${value}`),
                            ])}
                        />
                        <Filter
                            label={t('tasks.sort')}
                            value={state.sort}
                            allowAll={false}
                            onChange={(value) => navigate({ sort: value })}
                            options={options.sorts.map((value) => [
                                value,
                                t(`tasks.sort.${value}`),
                            ])}
                        />
                        <Button
                            variant="outline"
                            size="icon"
                            aria-label={t(
                                `tasks.direction.${state.dir === 'asc' ? 'desc' : 'asc'}`,
                            )}
                            onClick={() =>
                                navigate({
                                    dir: state.dir === 'asc' ? 'desc' : 'asc',
                                })
                            }
                        >
                            {state.dir === 'asc' ? <ArrowUp /> : <ArrowDown />}
                        </Button>

                        {state.view === 'table' && (
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button variant="outline" size="sm">
                                        <Columns3 aria-hidden="true" />
                                        {t('tasks.columns')}
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end">
                                    <DropdownMenuLabel>
                                        {t('tasks.columns')}
                                    </DropdownMenuLabel>
                                    {options.columns.map((column) => (
                                        <DropdownMenuCheckboxItem
                                            key={column}
                                            checked={columns.includes(column)}
                                            onCheckedChange={(checked) =>
                                                navigate({
                                                    columns: checked
                                                        ? options.columns.filter(
                                                              (c) =>
                                                                  c ===
                                                                      column ||
                                                                  columns.includes(
                                                                      c,
                                                                  ),
                                                          )
                                                        : columns.filter(
                                                              (c) =>
                                                                  c !== column,
                                                          ),
                                                })
                                            }
                                        >
                                            {t(`tasks.column.${column}`)}
                                        </DropdownMenuCheckboxItem>
                                    ))}
                                </DropdownMenuContent>
                            </DropdownMenu>
                        )}
                    </div>
                </div>

                <p className="text-sm text-muted-foreground" aria-live="polite">
                    {t('tasks.results', { count: items.total })}
                </p>

                {items.data.length === 0 ? (
                    <p className="rounded-lg border p-6 text-center text-sm text-muted-foreground">
                        {hasFilters ? t('tasks.no_results') : t('tasks.empty')}
                    </p>
                ) : state.view === 'table' ? (
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm">
                            <caption className="sr-only">
                                {t('tasks.table_caption', {
                                    project: project.name,
                                })}
                            </caption>
                            <thead className="bg-muted/50 text-left">
                                <tr>
                                    {['title', ...columns].map((column) => (
                                        <SortableHeader
                                            key={column}
                                            label={t(
                                                column === 'title'
                                                    ? 'tasks.task_title'
                                                    : `tasks.column.${column}`,
                                            )}
                                            sortKey={SORTABLE[column]}
                                            state={state}
                                            onSort={(sort, dir) =>
                                                navigate({ sort, dir })
                                            }
                                        />
                                    ))}
                                </tr>
                            </thead>
                            {groups.map((group) => (
                                <tbody key={group.key} className="divide-y">
                                    {state.group !== 'none' && (
                                        <tr className="bg-muted/30">
                                            <th
                                                scope="rowgroup"
                                                colSpan={columns.length + 1}
                                                className="px-3 py-1.5 text-left font-medium"
                                            >
                                                {groupLabel(group.key)} (
                                                {group.items.length})
                                            </th>
                                        </tr>
                                    )}
                                    {group.items.map((item) => (
                                        <tr key={item.id}>
                                            <td className="px-3 py-2">
                                                <TitleLink
                                                    item={item}
                                                    route={projectRoute}
                                                />
                                            </td>
                                            {columns.map((column) => (
                                                <td
                                                    key={column}
                                                    className="px-3 py-2 whitespace-nowrap"
                                                >
                                                    <Cell
                                                        column={column}
                                                        item={item}
                                                        {...props}
                                                        route={projectRoute}
                                                        locale={locale}
                                                    />
                                                </td>
                                            ))}
                                        </tr>
                                    ))}
                                </tbody>
                            ))}
                        </table>
                    </div>
                ) : (
                    <div className="space-y-4">
                        {groups.map((group) => (
                            <section key={group.key} className="space-y-2">
                                {state.group !== 'none' && (
                                    <h2 className="font-medium">
                                        {groupLabel(group.key)} (
                                        {group.items.length})
                                    </h2>
                                )}
                                <ul className="divide-y rounded-lg border">
                                    {group.items.map((item) => (
                                        <li
                                            key={item.id}
                                            className="flex flex-wrap items-center gap-3 px-3 py-2"
                                        >
                                            <Cell
                                                column="status"
                                                item={item}
                                                {...props}
                                                route={projectRoute}
                                                locale={locale}
                                            />
                                            <div className="min-w-0 flex-1">
                                                <TitleLink
                                                    item={item}
                                                    route={projectRoute}
                                                />
                                                <p className="text-xs text-muted-foreground">
                                                    {[
                                                        t(
                                                            `tasks.priority.${item.priority}`,
                                                        ),
                                                        t(
                                                            `tasks.category.${item.category}`,
                                                        ),
                                                        item.dueDate &&
                                                            formatDate(
                                                                item.dueDate,
                                                                locale,
                                                            ),
                                                        item.parentTitle,
                                                    ]
                                                        .filter(Boolean)
                                                        .join(' · ')}
                                                </p>
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        ))}
                    </div>
                )}

                {items.lastPage > 1 && (
                    <nav
                        aria-label={t('tasks.pagination')}
                        className="flex items-center justify-between gap-2"
                    >
                        <PageLink
                            href={items.prevUrl}
                            label={t('tasks.previous')}
                        />
                        <span className="text-sm text-muted-foreground">
                            {t('tasks.page', {
                                page: items.currentPage,
                                pages: items.lastPage,
                            })}
                        </span>
                        <PageLink
                            href={items.nextUrl}
                            label={t('tasks.next')}
                        />
                    </nav>
                )}
            </div>
        </>
    );
}

function formatDate(value: string, locale: string): string {
    return new Date(`${value}T00:00:00`).toLocaleDateString(locale);
}

function Filter({
    label,
    value,
    options,
    onChange,
    allowAll = true,
}: {
    label: string;
    value: string;
    options: [string, string][];
    onChange: (value: string) => void;
    allowAll?: boolean;
}) {
    const { t } = useTranslation();

    return (
        <label className="grid gap-1 text-xs text-muted-foreground">
            {label}
            <NativeSelect
                value={value}
                onChange={(event) => onChange(event.target.value)}
                className="h-8 w-auto text-foreground"
            >
                {allowAll && <option value="">{t('tasks.filter.all')}</option>}
                {options.map(([optionValue, optionLabel]) => (
                    <option key={optionValue} value={optionValue}>
                        {optionLabel}
                    </option>
                ))}
            </NativeSelect>
        </label>
    );
}

function SortableHeader({
    label,
    sortKey,
    state,
    onSort,
}: {
    label: string;
    sortKey?: string;
    state: ListState;
    onSort: (sort: string, dir: ListState['dir']) => void;
}) {
    const active = sortKey !== undefined && state.sort === sortKey;

    return (
        <th
            scope="col"
            aria-sort={
                active
                    ? state.dir === 'asc'
                        ? 'ascending'
                        : 'descending'
                    : undefined
            }
            className="px-3 py-2 font-medium whitespace-nowrap"
        >
            {sortKey ? (
                <button
                    type="button"
                    onClick={() =>
                        onSort(
                            sortKey,
                            active && state.dir === 'asc' ? 'desc' : 'asc',
                        )
                    }
                    className="inline-flex items-center gap-1 hover:underline"
                >
                    {label}
                    {active &&
                        (state.dir === 'asc' ? (
                            <ArrowUp className="size-3" aria-hidden="true" />
                        ) : (
                            <ArrowDown className="size-3" aria-hidden="true" />
                        ))}
                </button>
            ) : (
                label
            )}
        </th>
    );
}

function TitleLink({
    item,
    route,
}: {
    item: ListItem;
    route: { workspace: number; project: number };
}) {
    return (
        <span className="inline-flex items-center gap-1.5">
            {item.type === 'bug' && <BugMarker />}
            <Link
                href={WorkItemController.show({ ...route, item: item.id })}
                className={cn(
                    'font-medium hover:underline',
                    item.status.category === 'done' &&
                        'text-muted-foreground line-through',
                )}
            >
                {item.title}
            </Link>
            {item.severity && <SeverityBadge severity={item.severity} />}
        </span>
    );
}

function Cell({
    column,
    item,
    statuses,
    canUpdate,
    route,
    locale,
}: Props & {
    column: string;
    item: ListItem;
    route: { workspace: number; project: number };
    locale: string;
}) {
    const { t } = useTranslation();

    switch (column) {
        case 'status':
            return canUpdate ? (
                <NativeSelect
                    aria-label={t('tasks.status_of', { title: item.title })}
                    value={item.status.id}
                    onChange={(event) =>
                        router.patch(
                            WorkItemController.update.url({
                                ...route,
                                item: item.id,
                            }),
                            { status_id: Number(event.target.value) },
                            { preserveScroll: true, preserveState: true },
                        )
                    }
                    className={cn(
                        'h-7 w-auto border-transparent text-xs font-medium',
                        statusCategoryClasses[item.status.category],
                    )}
                >
                    {statuses.map((status) => (
                        <option key={status.id} value={status.id}>
                            {status.name}
                        </option>
                    ))}
                </NativeSelect>
            ) : (
                <span
                    className={cn(
                        'rounded px-2 py-0.5 text-xs font-medium',
                        statusCategoryClasses[item.status.category],
                    )}
                >
                    {item.status.name}
                </span>
            );
        case 'priority':
            return <>{t(`tasks.priority.${item.priority}`)}</>;
        case 'category':
            return <>{t(`tasks.category.${item.category}`)}</>;
        case 'due':
            return <>{item.dueDate ? formatDate(item.dueDate, locale) : '—'}</>;
        case 'estimate':
            return (
                <>
                    {item.estimatedMinutes !== null
                        ? `${item.estimatedMinutes} min`
                        : '—'}
                </>
            );
        case 'parent':
            return <>{item.parentTitle ?? '—'}</>;
        case 'updated':
            return (
                <>
                    {item.updatedAt ? (
                        <LocalTime value={item.updatedAt} options={DATE_ONLY} />
                    ) : (
                        '—'
                    )}
                </>
            );
        default:
            return null;
    }
}

function PageLink({ href, label }: { href: string | null; label: string }) {
    return href ? (
        <Button variant="outline" size="sm" asChild>
            <Link href={href} preserveScroll>
                {label}
            </Link>
        </Button>
    ) : (
        <Button variant="outline" size="sm" disabled>
            {label}
        </Button>
    );
}

ItemsIndex.layout = {
    breadcrumbs: [{ title: 'tasks.title', href: '' }],
};
