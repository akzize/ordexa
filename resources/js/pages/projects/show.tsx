import { Form, Head, Link, usePage } from '@inertiajs/react';
import { Archive, Pencil, Trash2 } from 'lucide-react';
import ProjectController from '@/actions/App/Modules/Project/Http/Controllers/ProjectController';
import InputError from '@/components/input-error';
import ProjectIcon from '@/components/project-icon';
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

type Props = {
    project: Project;
    parent: ProjectOption | null;
    subprojects: Project[];
    modules: string[];
    canUpdate: boolean;
};

export default function ProjectShow({
    project,
    parent,
    subprojects,
    modules,
    canUpdate,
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
