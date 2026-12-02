import { Form, Head, Link, usePage } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import ProjectController from '@/actions/App/Modules/Project/Http/Controllers/ProjectController';
import WorkItemController from '@/actions/App/Modules/WorkItem/Http/Controllers/WorkItemController';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { TaskList } from '@/components/task-list';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/hooks/use-translation';
import { formatHistoryValue } from '@/lib/tasks';
import type { HistoryEntry, StatusSummary, TaskSummary } from '@/lib/tasks';

type Props = {
    project: { id: number; name: string };
    item: TaskSummary & {
        creator: string | null;
        createdAt: string | null;
        parent: { id: number; title: string } | null;
    };
    subtasks: TaskSummary[];
    history: HistoryEntry[];
    statuses: StatusSummary[];
    parentOptions: { id: number; title: string }[];
    priorities: string[];
    categories: string[];
    canUpdate: boolean;
    canCreateSubtask: boolean;
};

export default function ItemShow({
    project,
    item,
    subtasks,
    history,
    statuses,
    parentOptions,
    priorities,
    categories,
    canUpdate,
    canCreateSubtask,
}: Props) {
    const { t, locale } = useTranslation();
    const { currentWorkspace, errors } = usePage().props;
    const projectRoute = {
        workspace: currentWorkspace?.id ?? 0,
        project: project.id,
    };
    const itemRoute = { ...projectRoute, item: item.id };
    const formatDate = (value: string) =>
        new Date(`${value}T00:00:00`).toLocaleDateString(locale);

    return (
        <>
            <Head title={item.title} />
            <div className="flex max-w-4xl flex-col gap-6 p-4">
                <div className="space-y-1">
                    <Link
                        href={ProjectController.show(projectRoute)}
                        className="text-sm text-muted-foreground hover:underline"
                    >
                        {project.name}
                    </Link>
                    {item.parent && (
                        <p className="text-sm text-muted-foreground">
                            {t('tasks.parent')}:{' '}
                            <Link
                                href={WorkItemController.show({
                                    ...projectRoute,
                                    item: item.parent.id,
                                })}
                                className="hover:underline"
                            >
                                {item.parent.title}
                            </Link>
                        </p>
                    )}
                    <h1 className="text-xl font-semibold">{item.title}</h1>
                    {item.creator && (
                        <p className="text-sm text-muted-foreground">
                            {t('tasks.created_by', { name: item.creator })}
                        </p>
                    )}
                </div>

                <InputError message={errors.item} />

                <section className="space-y-3">
                    <h2 className="font-medium">{t('tasks.details')}</h2>
                    <Form
                        {...WorkItemController.update.form(itemRoute)}
                        options={{ preserveScroll: true }}
                        className="space-y-4"
                    >
                        {({ processing, errors: formErrors }) => (
                            <fieldset
                                disabled={!canUpdate}
                                className="grid gap-4 sm:grid-cols-2"
                            >
                                <Field
                                    id="title"
                                    label={t('tasks.task_title')}
                                    error={formErrors.title}
                                    wide
                                >
                                    <Input
                                        id="title"
                                        name="title"
                                        defaultValue={item.title}
                                        required
                                        maxLength={255}
                                    />
                                </Field>

                                <Field
                                    id="status_id"
                                    label={t('tasks.status')}
                                    error={formErrors.status_id}
                                >
                                    <NativeSelect
                                        id="status_id"
                                        name="status_id"
                                        defaultValue={item.status.id}
                                    >
                                        {statuses.map((status) => (
                                            <option
                                                key={status.id}
                                                value={status.id}
                                            >
                                                {status.name}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </Field>

                                <Field
                                    id="priority"
                                    label={t('tasks.priority')}
                                    error={formErrors.priority}
                                >
                                    <NativeSelect
                                        id="priority"
                                        name="priority"
                                        defaultValue={item.priority}
                                    >
                                        {priorities.map((priority) => (
                                            <option
                                                key={priority}
                                                value={priority}
                                            >
                                                {t(
                                                    `tasks.priority.${priority}`,
                                                )}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </Field>

                                <Field
                                    id="category"
                                    label={t('tasks.category')}
                                    error={formErrors.category}
                                >
                                    <NativeSelect
                                        id="category"
                                        name="category"
                                        defaultValue={item.category}
                                    >
                                        {categories.map((category) => (
                                            <option
                                                key={category}
                                                value={category}
                                            >
                                                {t(
                                                    `tasks.category.${category}`,
                                                )}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </Field>

                                <Field
                                    id="parent_id"
                                    label={t('tasks.parent')}
                                    error={formErrors.parent_id}
                                >
                                    <NativeSelect
                                        id="parent_id"
                                        name="parent_id"
                                        defaultValue={item.parentId ?? ''}
                                    >
                                        <option value="">
                                            {t('tasks.no_parent')}
                                        </option>
                                        {parentOptions.map((option) => (
                                            <option
                                                key={option.id}
                                                value={option.id}
                                            >
                                                {option.title}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </Field>

                                <Field
                                    id="due_date"
                                    label={t('tasks.due_date')}
                                    error={formErrors.due_date}
                                >
                                    <Input
                                        id="due_date"
                                        name="due_date"
                                        type="date"
                                        defaultValue={item.dueDate ?? ''}
                                    />
                                </Field>

                                <Field
                                    id="estimated_minutes"
                                    label={t('tasks.estimate')}
                                    error={formErrors.estimated_minutes}
                                >
                                    <Input
                                        id="estimated_minutes"
                                        name="estimated_minutes"
                                        type="number"
                                        min={1}
                                        defaultValue={
                                            item.estimatedMinutes ?? ''
                                        }
                                    />
                                </Field>

                                {canUpdate && (
                                    <div className="flex gap-2 sm:col-span-2">
                                        <Button
                                            disabled={processing}
                                            data-test="update-task-button"
                                        >
                                            {t('common.save')}
                                        </Button>
                                        <TrashTaskDialog route={itemRoute} />
                                    </div>
                                )}
                            </fieldset>
                        )}
                    </Form>
                </section>

                <section className="space-y-2">
                    <h2 className="font-medium">{t('tasks.subtasks')}</h2>
                    <TaskList
                        route={projectRoute}
                        tasks={subtasks}
                        parentId={item.id}
                        canCreate={canCreateSubtask}
                        emptyLabel={t('tasks.no_subtasks')}
                        placeholder={t('tasks.new_subtask_placeholder')}
                    />
                </section>

                <section className="space-y-2">
                    <h2 className="font-medium">{t('tasks.history')}</h2>
                    {history.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            {t('tasks.no_history')}
                        </p>
                    ) : (
                        <ol className="space-y-1 text-sm">
                            {history.map((entry) => (
                                <li key={entry.id} className="flex gap-3">
                                    <time
                                        dateTime={entry.occurredAt}
                                        className="shrink-0 text-muted-foreground tabular-nums"
                                    >
                                        {new Date(
                                            entry.occurredAt,
                                        ).toLocaleString(locale, {
                                            dateStyle: 'short',
                                            timeStyle: 'short',
                                        })}
                                    </time>
                                    <span>
                                        {t('tasks.change', {
                                            field: t(
                                                `tasks.field.${entry.field}`,
                                            ),
                                            from: formatHistoryValue(
                                                entry.field,
                                                entry.from,
                                                t,
                                                formatDate,
                                            ),
                                            to: formatHistoryValue(
                                                entry.field,
                                                entry.to,
                                                t,
                                                formatDate,
                                            ),
                                        })}
                                    </span>
                                </li>
                            ))}
                        </ol>
                    )}
                </section>
            </div>
        </>
    );
}

function TrashTaskDialog({
    route,
}: {
    route: { workspace: number; project: number; item: number };
}) {
    const { t } = useTranslation();

    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button type="button" variant="outline">
                    <Trash2 aria-hidden="true" />
                    {t('tasks.trash')}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>{t('tasks.trash')}</DialogTitle>
                <DialogDescription>
                    {t('projects.trash_confirm_description')}
                </DialogDescription>
                <Form {...WorkItemController.destroy.form(route)}>
                    {({ processing }) => (
                        <DialogFooter className="gap-2">
                            <DialogClose asChild>
                                <Button type="button" variant="secondary">
                                    {t('common.cancel')}
                                </Button>
                            </DialogClose>
                            <Button variant="destructive" disabled={processing}>
                                {t('tasks.trash')}
                            </Button>
                        </DialogFooter>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

function Field({
    id,
    label,
    error,
    wide = false,
    children,
}: {
    id: string;
    label: string;
    error?: string;
    wide?: boolean;
    children: React.ReactNode;
}) {
    return (
        <div className={wide ? 'grid gap-2 sm:col-span-2' : 'grid gap-2'}>
            <Label htmlFor={id}>{label}</Label>
            {children}
            <InputError message={error} />
        </div>
    );
}

ItemShow.layout = {
    breadcrumbs: [{ title: 'tasks.title', href: '' }],
};
