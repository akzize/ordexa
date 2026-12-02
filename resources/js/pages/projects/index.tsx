import { Form, Head, Link, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import ProjectController from '@/actions/App/Modules/Project/Http/Controllers/ProjectController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import ProjectIcon from '@/components/project-icon';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useHydrated } from '@/hooks/use-hydrated';
import { useTranslation } from '@/hooks/use-translation';
import { buildTree } from '@/lib/projects';
import type { Project, ProjectOption } from '@/lib/projects';
import { cn } from '@/lib/utils';

type View = 'active' | 'archived' | 'trash';

type Props = {
    view: View;
    projects: Project[];
    parentOptions: ProjectOption[];
    canCreate: boolean;
};

const VIEWS: View[] = ['active', 'archived', 'trash'];

export default function ProjectsIndex({
    view,
    projects,
    parentOptions,
    canCreate,
}: Props) {
    const { t, locale } = useTranslation();
    const { currentWorkspace, errors } = usePage().props;
    const workspace = { workspace: currentWorkspace?.id ?? 0 };
    // Archive and trash times are timestamps: format them in the viewer's timezone after hydration.
    const hydrated = useHydrated();
    const formatDate = (value: string) =>
        hydrated ? new Date(value).toLocaleDateString(locale) : '';

    const rows =
        view === 'active'
            ? buildTree(projects)
            : projects.map((project) => ({ project, depth: 0 }));

    return (
        <>
            <Head title={t('projects.title')} />
            <div className="flex flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title={t('projects.title')}
                        description={t('projects.description')}
                    />
                    {canCreate && (
                        <CreateProjectDialog
                            workspace={workspace}
                            parentOptions={parentOptions}
                        />
                    )}
                </div>

                <nav aria-label={t('projects.title')} className="flex gap-1">
                    {VIEWS.map((key) => (
                        <Link
                            key={key}
                            href={`${ProjectController.index.url(workspace)}${key === 'active' ? '' : `?view=${key}`}`}
                            aria-current={view === key ? 'page' : undefined}
                            className={cn(
                                'rounded-md px-3 py-1.5 text-sm',
                                view === key
                                    ? 'bg-muted font-medium'
                                    : 'text-muted-foreground hover:text-foreground',
                            )}
                        >
                            {t(`projects.view.${key}`)}
                        </Link>
                    ))}
                </nav>

                <InputError message={errors.project} />

                {rows.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {t(
                            view === 'active'
                                ? 'projects.empty'
                                : `projects.empty_${view}`,
                        )}
                    </p>
                ) : (
                    <ul className="divide-y rounded-lg border">
                        {rows.map(({ project, depth }) => (
                            <li
                                key={project.id}
                                className="flex items-center gap-3 px-3 py-2"
                                style={{
                                    paddingInlineStart: `${0.75 + depth * 1.5}rem`,
                                }}
                            >
                                <ProjectIcon
                                    icon={project.icon}
                                    color={project.color}
                                />
                                <div className="min-w-0 flex-1">
                                    {view === 'trash' ? (
                                        <span className="font-medium">
                                            {project.name}
                                        </span>
                                    ) : (
                                        <Link
                                            href={ProjectController.show({
                                                ...workspace,
                                                project: project.id,
                                            })}
                                            className="font-medium hover:underline"
                                        >
                                            {project.name}
                                        </Link>
                                    )}
                                    {view !== 'active' && (
                                        <p className="text-xs text-muted-foreground">
                                            {view === 'archived' &&
                                                project.archivedAt &&
                                                t('projects.archived_on', {
                                                    date: formatDate(
                                                        project.archivedAt,
                                                    ),
                                                })}
                                            {view === 'trash' &&
                                                project.deletedAt &&
                                                t('projects.trashed_on', {
                                                    date: formatDate(
                                                        project.deletedAt,
                                                    ),
                                                })}
                                        </p>
                                    )}
                                </div>

                                <Badge variant="secondary">
                                    {t(`projects.status.${project.status}`)}
                                </Badge>

                                {view === 'active' &&
                                    project.progress !== null && (
                                        <span className="w-12 text-right text-sm text-muted-foreground tabular-nums">
                                            {project.progress}%
                                        </span>
                                    )}

                                {canCreate && view === 'archived' && (
                                    <Form
                                        {...ProjectController.unarchive.form({
                                            ...workspace,
                                            project: project.id,
                                        })}
                                    >
                                        {({ processing }) => (
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                disabled={processing}
                                            >
                                                {t('projects.unarchive')}
                                            </Button>
                                        )}
                                    </Form>
                                )}

                                {canCreate && view === 'trash' && (
                                    <Form
                                        {...ProjectController.restore.form({
                                            ...workspace,
                                            project: project.id,
                                        })}
                                    >
                                        {({ processing }) => (
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                disabled={processing}
                                            >
                                                {t('projects.restore')}
                                            </Button>
                                        )}
                                    </Form>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}

function CreateProjectDialog({
    workspace,
    parentOptions,
}: {
    workspace: { workspace: number };
    parentOptions: ProjectOption[];
}) {
    const { t } = useTranslation();
    // The shell's "New project" action links here with ?new=1 to open the form directly.
    const { url } = usePage();
    const openOnLoad = new URLSearchParams(url.split('?')[1] ?? '').has('new');

    return (
        <Dialog defaultOpen={openOnLoad}>
            <DialogTrigger asChild>
                <Button data-test="new-project-button">
                    <Plus aria-hidden="true" />
                    {t('projects.new')}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>{t('projects.new')}</DialogTitle>
                <DialogDescription>
                    {t('projects.description')}
                </DialogDescription>

                <Form
                    {...ProjectController.store.form(workspace)}
                    className="space-y-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <input type="hidden" name="status" value="active" />
                            <input
                                type="hidden"
                                name="progress_mode"
                                value="calculated"
                            />

                            <div className="grid gap-2">
                                <Label htmlFor="new-project-name">
                                    {t('projects.name')}
                                </Label>
                                <Input
                                    id="new-project-name"
                                    name="name"
                                    required
                                    maxLength={255}
                                    autoFocus
                                />
                                <InputError message={errors.name} />
                            </div>

                            {parentOptions.length > 0 && (
                                <div className="grid gap-2">
                                    <Label htmlFor="new-project-parent">
                                        {t('projects.parent')}
                                    </Label>
                                    <NativeSelect
                                        id="new-project-parent"
                                        name="parent_id"
                                        defaultValue=""
                                    >
                                        <option value="">
                                            {t('projects.no_parent')}
                                        </option>
                                        {parentOptions.map((option) => (
                                            <option
                                                key={option.id}
                                                value={option.id}
                                            >
                                                {option.name}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                    <InputError message={errors.parent_id} />
                                </div>
                            )}

                            <DialogFooter>
                                <Button
                                    disabled={processing}
                                    data-test="create-project-button"
                                >
                                    {t('projects.create')}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

ProjectsIndex.layout = {
    breadcrumbs: [{ title: 'projects.title', href: '' }],
};
