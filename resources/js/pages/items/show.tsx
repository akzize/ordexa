import { Form, Head, Link, usePage } from '@inertiajs/react';
import { Link as LinkIcon, Trash2, X } from 'lucide-react';
import ProjectController from '@/actions/App/Modules/Project/Http/Controllers/ProjectController';
import WorkItemController from '@/actions/App/Modules/WorkItem/Http/Controllers/WorkItemController';
import ContentController from '@/actions/App/Modules/Content/Http/Controllers/ContentController';
import { BlockEditor } from '@/components/block-editor';
import type { EditorDocument } from '@/components/block-editor';
import { BugMarker, SeverityBadge } from '@/components/bug-badges';
import InputError from '@/components/input-error';
import { LocalTime } from '@/components/local-time';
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
import { Textarea } from '@/components/ui/textarea';
import { useHydrated } from '@/hooks/use-hydrated';
import { useTranslation } from '@/hooks/use-translation';
import { formatHistoryValue, statusCategoryClasses } from '@/lib/tasks';
import type {
    BugDetails,
    BugSeverity,
    HistoryEntry,
    StatusSummary,
    TaskSummary,
} from '@/lib/tasks';
import { cn } from '@/lib/utils';

type Props = {
    project: { id: number; name: string };
    item: TaskSummary & {
        creator: string | null;
        createdAt: string | null;
        parent: { id: number; title: string } | null;
        bug: BugDetails | null;
    };
    description: EditorDocument | null;
    links: { id: number; item: TaskSummary }[];
    linkedFrom: TaskSummary[];
    linkOptions: { id: number; type: TaskSummary['type']; title: string }[];
    severities: BugSeverity[];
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
    description,
    links,
    linkedFrom,
    linkOptions,
    severities,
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
    const hydrated = useHydrated();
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
                    <h1 className="flex items-center gap-2 text-xl font-semibold">
                        {item.bug && <BugMarker className="size-5" />}
                        {item.title}
                    </h1>
                    {item.bug && (
                        <div className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                            <SeverityBadge severity={item.bug.severity} />
                            {item.bug.resolvedAt && (
                                <span className="inline-flex items-center rounded-full bg-mint-container px-2 py-0.5 font-display text-label-sm text-on-mint-container">
                                    {/* A timestamp: formatted in the viewer's timezone, after hydration. */}
                                    {t('bugs.resolved_on', {
                                        date: hydrated
                                            ? new Date(
                                                  item.bug.resolvedAt,
                                              ).toLocaleDateString(locale)
                                            : '',
                                    })}
                                </span>
                            )}
                        </div>
                    )}
                    {item.creator && (
                        <p className="text-sm text-muted-foreground">
                            {t('tasks.created_by', { name: item.creator })}
                        </p>
                    )}
                </div>

                <InputError message={errors.item} />

                <section className="space-y-2">
                    <h2 className="font-medium">{t('tasks.description')}</h2>
                    <BlockEditor
                        initial={description}
                        saveUrl={ContentController.saveDescription.url(
                            itemRoute,
                        )}
                        uploadUrl={
                            canUpdate
                                ? ContentController.upload.url(projectRoute)
                                : null
                        }
                        editable={canUpdate}
                        label={t('tasks.description')}
                    />
                </section>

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

                                {item.bug && (
                                    <BugFields
                                        bug={item.bug}
                                        severities={severities}
                                        errors={formErrors}
                                    />
                                )}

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

                {item.bug && (
                    <RelatedItems
                        itemRoute={itemRoute}
                        projectRoute={projectRoute}
                        links={links}
                        options={linkOptions}
                        canUpdate={canUpdate}
                    />
                )}

                {linkedFrom.length > 0 && (
                    <section className="space-y-2">
                        <h2 className="font-medium">{t('bugs.linked_from')}</h2>
                        <ul className="divide-y rounded-lg border">
                            {linkedFrom.map((source) => (
                                <li
                                    key={source.id}
                                    className="flex items-center gap-3 px-3 py-2"
                                >
                                    {source.severity && (
                                        <SeverityBadge
                                            severity={source.severity}
                                        />
                                    )}
                                    <Link
                                        href={WorkItemController.show({
                                            ...projectRoute,
                                            item: source.id,
                                        })}
                                        className="min-w-0 flex-1 truncate hover:underline"
                                    >
                                        {source.title}
                                    </Link>
                                    <span className="text-xs text-muted-foreground">
                                        {source.status.name}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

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
                                    <LocalTime
                                        value={entry.occurredAt}
                                        className="shrink-0 text-muted-foreground tabular-nums"
                                    />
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

/** Bug-only inputs inside the item form (same form, same Save button). */
function BugFields({
    bug,
    severities,
    errors,
}: {
    bug: BugDetails;
    severities: BugSeverity[];
    errors: Record<string, string | undefined>;
}) {
    const { t } = useTranslation();
    const text = (
        name: 'steps' | 'expected' | 'actual' | 'resolution',
        value: string | null,
    ) => (
        <Field
            id={name}
            label={t(`bugs.field.${name}`)}
            error={errors[name]}
            wide
        >
            <Textarea
                id={name}
                name={name}
                defaultValue={value ?? ''}
                maxLength={10000}
                rows={3}
            />
        </Field>
    );

    return (
        <>
            <Field
                id="severity"
                label={t('bugs.severity')}
                error={errors.severity}
            >
                <NativeSelect
                    id="severity"
                    name="severity"
                    defaultValue={bug.severity}
                >
                    {severities.map((severity) => (
                        <option key={severity} value={severity}>
                            {t(`bugs.severity.${severity}`)}
                        </option>
                    ))}
                </NativeSelect>
            </Field>
            <Field
                id="affected_version"
                label={t('bugs.field.affected_version')}
                error={errors.affected_version}
            >
                <Input
                    id="affected_version"
                    name="affected_version"
                    defaultValue={bug.affectedVersion ?? ''}
                    maxLength={100}
                />
            </Field>
            <Field
                id="environment"
                label={t('bugs.field.environment')}
                error={errors.environment}
                wide
            >
                <Input
                    id="environment"
                    name="environment"
                    defaultValue={bug.environment ?? ''}
                    maxLength={255}
                    placeholder={t('bugs.environment_placeholder')}
                />
            </Field>
            {text('steps', bug.steps)}
            {text('expected', bug.expected)}
            {text('actual', bug.actual)}
            {text('resolution', bug.resolution)}
        </>
    );
}

/** A bug's related items: list with remove buttons, plus an add form. */
function RelatedItems({
    itemRoute,
    projectRoute,
    links,
    options,
    canUpdate,
}: {
    itemRoute: { workspace: number; project: number; item: number };
    projectRoute: { workspace: number; project: number };
    links: { id: number; item: TaskSummary }[];
    options: { id: number; type: TaskSummary['type']; title: string }[];
    canUpdate: boolean;
}) {
    const { t } = useTranslation();

    return (
        <section className="space-y-3">
            <h2 className="font-medium">{t('bugs.related')}</h2>
            {links.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    {t('bugs.no_related')}
                </p>
            ) : (
                <ul className="divide-y rounded-lg border">
                    {links.map((link) => (
                        <li
                            key={link.id}
                            className="flex items-center gap-3 px-3 py-2"
                        >
                            {link.item.type === 'bug' && <BugMarker />}
                            <Link
                                href={WorkItemController.show({
                                    ...projectRoute,
                                    item: link.item.id,
                                })}
                                className={cn(
                                    'min-w-0 flex-1 truncate hover:underline',
                                    link.item.status.category === 'done' &&
                                        'text-muted-foreground line-through',
                                )}
                            >
                                {link.item.title}
                            </Link>
                            <span
                                className={cn(
                                    'shrink-0 rounded px-2 py-0.5 text-xs font-medium',
                                    statusCategoryClasses[
                                        link.item.status.category
                                    ],
                                )}
                            >
                                {link.item.status.name}
                            </span>
                            {canUpdate && (
                                <Form
                                    {...WorkItemController.unlink.form({
                                        ...itemRoute,
                                        link: link.id,
                                    })}
                                    options={{ preserveScroll: true }}
                                >
                                    {({ processing }) => (
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            className="size-7"
                                            disabled={processing}
                                            aria-label={t('bugs.unlink', {
                                                title: link.item.title,
                                            })}
                                        >
                                            <X aria-hidden="true" />
                                        </Button>
                                    )}
                                </Form>
                            )}
                        </li>
                    ))}
                </ul>
            )}

            {canUpdate && options.length > 0 && (
                <Form
                    {...WorkItemController.link.form(itemRoute)}
                    resetOnSuccess
                    options={{ preserveScroll: true }}
                    className="flex flex-wrap gap-2"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="min-w-48 flex-1">
                                <NativeSelect
                                    name="target_id"
                                    aria-label={t('bugs.link_item')}
                                    required
                                    defaultValue=""
                                >
                                    <option value="" disabled>
                                        {t('bugs.link_item')}
                                    </option>
                                    {options.map((option) => (
                                        <option
                                            key={option.id}
                                            value={option.id}
                                        >
                                            {option.type === 'bug'
                                                ? `${t('bugs.bug')}: ${option.title}`
                                                : option.title}
                                        </option>
                                    ))}
                                </NativeSelect>
                                <InputError message={errors.target_id} />
                            </div>
                            <Button variant="outline" disabled={processing}>
                                <LinkIcon aria-hidden="true" />
                                {t('bugs.link')}
                            </Button>
                        </>
                    )}
                </Form>
            )}
        </section>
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
