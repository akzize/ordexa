import { Form, Head, Link, usePage } from '@inertiajs/react';
import { Archive, Pencil, Trash2 } from 'lucide-react';
import ProjectController from '@/actions/App/Modules/Project/Http/Controllers/ProjectController';
import InputError from '@/components/input-error';
import WorkItemController from '@/actions/App/Modules/WorkItem/Http/Controllers/WorkItemController';
import ContentController from '@/actions/App/Modules/Content/Http/Controllers/ContentController';
import { BlockEditor } from '@/components/block-editor';
import type { EditorDocument } from '@/components/block-editor';
import { BugList } from '@/components/bug-list';
import { LocalTime } from '@/components/local-time';
import ProjectIcon from '@/components/project-icon';
import { TaskList } from '@/components/task-list';
import { Badge } from '@/components/ui/badge';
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
import { useTranslation } from '@/hooks/use-translation';
import type { Project, ProjectOption } from '@/lib/projects';
import type { BugSeverity, TaskSummary } from '@/lib/tasks';

type Props = {
    project: Project;
    parent: ProjectOption | null;
    subprojects: Project[];
    modules: string[];
    canUpdate: boolean;
    notes: EditorDocument | null;
    canEditNotes: boolean;
    tasks: TaskSummary[];
    bugs: TaskSummary[];
    trashedTasks: TaskSummary[];
    canCreateTask: boolean;
    canCreateBug: boolean;
    severities: BugSeverity[];
    activity: ActivityEntry[];
};

type ActivityEntry = {
    id: number;
    kind: string;
    actor: string | null;
    payload: Record<string, string | null>;
    occurredAt: string;
};

export default function ProjectShow({
    project,
    parent,
    subprojects,
    modules,
    canUpdate,
    notes,
    canEditNotes,
    tasks,
    bugs,
    trashedTasks,
    canCreateTask,
    canCreateBug,
    severities,
    activity,
}: Props) {
    const { t, locale } = useTranslation();
    const { currentWorkspace, errors } = usePage().props;
    const route = { workspace: currentWorkspace?.id ?? 0, project: project.id };
    const formatDate = (value: string) =>
        new Date(`${value}T00:00:00`).toLocaleDateString(locale);

    return (
        <>
            <Head title={project.name} />
            <div className="flex max-w-4xl flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="flex items-start gap-3">
                        <ProjectIcon
                            icon={project.icon}
                            color={project.color}
                            className="size-10"
                        />
                        <div className="space-y-1">
                            <h1 className="text-xl font-semibold">
                                {project.name}
                            </h1>
                            <div className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                                <Badge variant="secondary">
                                    {t(`projects.status.${project.status}`)}
                                </Badge>
                                {parent && (
                                    <Link
                                        href={ProjectController.show({
                                            workspace: route.workspace,
                                            project: parent.id,
                                        })}
                                        className="hover:underline"
                                    >
                                        {t('projects.parent')}: {parent.name}
                                    </Link>
                                )}
                            </div>
                        </div>
                    </div>

                    {canUpdate && (
                        <div className="flex flex-wrap gap-2">
                            <Button variant="outline" size="sm" asChild>
                                <Link href={ProjectController.edit(route)}>
                                    <Pencil aria-hidden="true" />
                                    {t('projects.edit')}
                                </Link>
                            </Button>
                            <Form {...ProjectController.archive.form(route)}>
                                {({ processing }) => (
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        disabled={processing}
                                    >
                                        <Archive aria-hidden="true" />
                                        {t('projects.archive')}
                                    </Button>
                                )}
                            </Form>
                            <TrashProjectDialog route={route} />
                        </div>
                    )}
                </div>

                <InputError message={errors.project} />

                <section className="space-y-2">
                    <h2 className="font-medium">{t('projects.notes')}</h2>
                    <BlockEditor
                        initial={notes}
                        saveUrl={ContentController.saveNotes.url(route)}
                        uploadUrl={
                            canEditNotes
                                ? ContentController.upload.url(route)
                                : null
                        }
                        editable={canEditNotes}
                        label={t('projects.notes')}
                    />
                </section>

                {project.description && (
                    <p className="whitespace-pre-line">{project.description}</p>
                )}

                <dl className="grid gap-4 sm:grid-cols-3">
                    <div>
                        <dt className="text-sm text-muted-foreground">
                            {t('projects.progress')}
                        </dt>
                        <dd className="font-medium">
                            {project.progress === null
                                ? t('projects.no_progress')
                                : `${project.progress}%`}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-sm text-muted-foreground">
                            {t('projects.start_date')}
                        </dt>
                        <dd className="font-medium">
                            {project.startDate
                                ? formatDate(project.startDate)
                                : '—'}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-sm text-muted-foreground">
                            {t('projects.due_date')}
                        </dt>
                        <dd className="font-medium">
                            {project.dueDate
                                ? formatDate(project.dueDate)
                                : '—'}
                        </dd>
                    </div>
                </dl>

                {modules.includes('tasks') && (
                    <section className="space-y-2">
                        <div className="flex items-center justify-between gap-2">
                            <h2 className="font-medium">{t('tasks.title')}</h2>
                            <Link
                                href={WorkItemController.index(route)}
                                className="text-sm text-primary hover:underline"
                            >
                                {t('tasks.open_list')}
                            </Link>
                            <Link
                                href={WorkItemController.board(route)}
                                className="text-sm text-primary hover:underline"
                            >
                                {t('board.title')}
                            </Link>
                        </div>
                        <TaskList
                            route={route}
                            tasks={tasks}
                            canCreate={canCreateTask}
                            emptyLabel={t('tasks.empty')}
                            placeholder={t('tasks.new_placeholder')}
                        />
                    </section>
                )}

                {modules.includes('bugs') && (
                    <section className="space-y-2">
                        <div className="flex items-center justify-between gap-2">
                            <h2 className="font-medium">{t('bugs.title')}</h2>
                            <Link
                                href={WorkItemController.index(route, {
                                    query: { type: 'bug' },
                                })}
                                className="text-sm text-primary hover:underline"
                            >
                                {t('bugs.open_list')}
                            </Link>
                        </div>
                        <BugList
                            route={route}
                            bugs={bugs}
                            severities={severities}
                            canCreate={canCreateBug}
                        />
                    </section>
                )}

                {canUpdate && trashedTasks.length > 0 && (
                    <section className="space-y-2">
                        <h2 className="font-medium">{t('tasks.trashed')}</h2>
                        <ul className="divide-y rounded-lg border">
                            {trashedTasks.map((task) => (
                                <li
                                    key={task.id}
                                    className="flex items-center gap-3 px-3 py-2"
                                >
                                    <span className="flex-1 text-muted-foreground">
                                        {task.title}
                                    </span>
                                    <Form
                                        {...WorkItemController.restore.form({
                                            ...route,
                                            item: task.id,
                                        })}
                                        options={{ preserveScroll: true }}
                                    >
                                        {({ processing }) => (
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                disabled={processing}
                                            >
                                                {t('tasks.restore')}
                                            </Button>
                                        )}
                                    </Form>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                {modules.includes('activity') && (
                    <section className="space-y-2">
                        <h2 className="font-medium">{t('activity.title')}</h2>
                        {activity.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                {t('activity.empty')}
                            </p>
                        ) : (
                            <ol className="space-y-1 text-sm">
                                {activity.map((entry) => (
                                    <li key={entry.id} className="flex gap-3">
                                        <LocalTime
                                            value={entry.occurredAt}
                                            className="shrink-0 text-muted-foreground tabular-nums"
                                        />
                                        <span>
                                            {t(`activity.${entry.kind}`, {
                                                actor:
                                                    entry.actor ??
                                                    t('activity.someone'),
                                                title:
                                                    entry.payload.title ?? '',
                                                from: entry.payload.from ?? '',
                                                to: entry.payload.to ?? '',
                                            })}
                                        </span>
                                    </li>
                                ))}
                            </ol>
                        )}
                    </section>
                )}

                <section className="space-y-2">
                    <h2 className="font-medium">{t('projects.modules')}</h2>
                    <div className="flex flex-wrap gap-2">
                        {modules.map((key) => (
                            <Badge key={key} variant="outline">
                                {t(`projects.module.${key}`)}
                            </Badge>
                        ))}
                    </div>
                </section>

                <section className="space-y-2">
                    <h2 className="font-medium">{t('projects.subprojects')}</h2>
                    {subprojects.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            {t('projects.no_subprojects')}
                        </p>
                    ) : (
                        <ul className="divide-y rounded-lg border">
                            {subprojects.map((child) => (
                                <li
                                    key={child.id}
                                    className="flex items-center gap-3 px-3 py-2"
                                >
                                    <ProjectIcon
                                        icon={child.icon}
                                        color={child.color}
                                    />
                                    <Link
                                        href={ProjectController.show({
                                            workspace: route.workspace,
                                            project: child.id,
                                        })}
                                        className="flex-1 font-medium hover:underline"
                                    >
                                        {child.name}
                                    </Link>
                                    <Badge variant="secondary">
                                        {t(`projects.status.${child.status}`)}
                                    </Badge>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </>
    );
}

function TrashProjectDialog({
    route,
}: {
    route: { workspace: number; project: number };
}) {
    const { t } = useTranslation();

    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button variant="outline" size="sm">
                    <Trash2 aria-hidden="true" />
                    {t('projects.trash')}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>{t('projects.trash_confirm_title')}</DialogTitle>
                <DialogDescription>
                    {t('projects.trash_confirm_description')}
                </DialogDescription>
                <Form {...ProjectController.destroy.form(route)}>
                    {({ processing }) => (
                        <DialogFooter className="gap-2">
                            <DialogClose asChild>
                                <Button variant="secondary">
                                    {t('common.cancel')}
                                </Button>
                            </DialogClose>
                            <Button variant="destructive" disabled={processing}>
                                {t('projects.trash')}
                            </Button>
                        </DialogFooter>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

ProjectShow.layout = {
    breadcrumbs: [{ title: 'projects.title', href: '' }],
};
