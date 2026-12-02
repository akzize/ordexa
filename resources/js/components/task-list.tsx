import { Form, Link } from '@inertiajs/react';
import WorkItemController from '@/actions/App/Modules/WorkItem/Http/Controllers/WorkItemController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTranslation } from '@/hooks/use-translation';
import { statusCategoryClasses } from '@/lib/tasks';
import type { TaskSummary } from '@/lib/tasks';
import { cn } from '@/lib/utils';

type Route = { workspace: number; project: number };

/** Tasks (or subtasks) with an optional quick-add field. */
export function TaskList({
    route,
    tasks,
    parentId,
    canCreate,
    emptyLabel,
    placeholder,
}: {
    route: Route;
    tasks: TaskSummary[];
    parentId?: number;
    canCreate: boolean;
    emptyLabel: string;
    placeholder: string;
}) {
    const { t, locale } = useTranslation();

    return (
        <div className="space-y-3">
            {tasks.length === 0 ? (
                <p className="text-sm text-muted-foreground">{emptyLabel}</p>
            ) : (
                <ul className="divide-y rounded-lg border">
                    {tasks.map((task) => (
                        <li
                            key={task.id}
                            className="flex items-center gap-3 px-3 py-2"
                        >
                            <span
                                className={cn(
                                    'shrink-0 rounded px-2 py-0.5 text-xs font-medium',
                                    statusCategoryClasses[task.status.category],
                                )}
                            >
                                {task.status.name}
                            </span>
                            <Link
                                href={WorkItemController.show({
                                    ...route,
                                    item: task.id,
                                })}
                                className={cn(
                                    'min-w-0 flex-1 truncate hover:underline',
                                    task.status.category === 'done' &&
                                        'text-muted-foreground line-through',
                                )}
                            >
                                {task.title}
                            </Link>
                            {task.dueDate && (
                                <span className="text-xs text-muted-foreground tabular-nums">
                                    {new Date(
                                        `${task.dueDate}T00:00:00`,
                                    ).toLocaleDateString(locale)}
                                </span>
                            )}
                        </li>
                    ))}
                </ul>
            )}

            {canCreate && (
                <Form
                    {...WorkItemController.store.form(route)}
                    resetOnSuccess
                    options={{ preserveScroll: true }}
                    className="flex gap-2"
                >
                    {({ processing, errors }) => (
                        <>
                            {parentId !== undefined && (
                                <input
                                    type="hidden"
                                    name="parent_id"
                                    value={parentId}
                                />
                            )}
                            <div className="flex-1">
                                <Input
                                    name="title"
                                    aria-label={placeholder}
                                    placeholder={placeholder}
                                    required
                                    maxLength={255}
                                />
                                <InputError message={errors.title} />
                            </div>
                            <Button variant="outline" disabled={processing}>
                                {t('tasks.add')}
                            </Button>
                        </>
                    )}
                </Form>
            )}
        </div>
    );
}
