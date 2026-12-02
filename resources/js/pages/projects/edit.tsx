import { Form, Head, usePage } from '@inertiajs/react';
import { useState } from 'react';
import ProjectController from '@/actions/App/Modules/Project/Http/Controllers/ProjectController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { NativeSelect, Textarea } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/hooks/use-translation';
import type { Project, ProjectOption } from '@/lib/projects';

type Props = {
    project: Project;
    modules: string[];
    parentOptions: ProjectOption[];
    statuses: string[];
    icons: string[];
    colors: string[];
    moduleKeys: string[];
};

export default function ProjectEdit({
    project,
    modules,
    parentOptions,
    statuses,
    icons,
    colors,
    moduleKeys,
}: Props) {
    const { t } = useTranslation();
    const { currentWorkspace } = usePage().props;
    const [progressMode, setProgressMode] = useState(project.progressMode);

    return (
        <>
            <Head title={t('projects.settings')} />
            <div className="max-w-2xl space-y-6 p-4">
                <Heading
                    title={t('projects.settings')}
                    description={project.name}
                />

                <Form
                    {...ProjectController.update.form({
                        workspace: currentWorkspace?.id ?? 0,
                        project: project.id,
                    })}
                    className="space-y-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <Field
                                id="name"
                                label={t('projects.name')}
                                error={errors.name}
                            >
                                <Input
                                    id="name"
                                    name="name"
                                    defaultValue={project.name}
                                    required
                                    maxLength={255}
                                />
                            </Field>

                            <Field
                                id="description"
                                label={t('projects.description_label')}
                                error={errors.description}
                            >
                                <Textarea
                                    id="description"
                                    name="description"
                                    defaultValue={project.description ?? ''}
                                    maxLength={5000}
                                />
                            </Field>

                            <div className="grid gap-6 sm:grid-cols-2">
                                <Field
                                    id="status"
                                    label={t('projects.status')}
                                    error={errors.status}
                                >
                                    <NativeSelect
                                        id="status"
                                        name="status"
                                        defaultValue={project.status}
                                    >
                                        {statuses.map((status) => (
                                            <option key={status} value={status}>
                                                {t(`projects.status.${status}`)}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </Field>

                                <Field
                                    id="parent_id"
                                    label={t('projects.parent')}
                                    error={errors.parent_id}
                                >
                                    <NativeSelect
                                        id="parent_id"
                                        name="parent_id"
                                        defaultValue={project.parentId ?? ''}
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
                                </Field>

                                <Field
                                    id="start_date"
                                    label={t('projects.start_date')}
                                    error={errors.start_date}
                                >
                                    <Input
                                        id="start_date"
                                        name="start_date"
                                        type="date"
                                        defaultValue={project.startDate ?? ''}
                                    />
                                </Field>

                                <Field
                                    id="due_date"
                                    label={t('projects.due_date')}
                                    error={errors.due_date}
                                >
                                    <Input
                                        id="due_date"
                                        name="due_date"
                                        type="date"
                                        defaultValue={project.dueDate ?? ''}
                                    />
                                </Field>

                                <Field
                                    id="icon"
                                    label={t('projects.icon')}
                                    error={errors.icon}
                                >
                                    <NativeSelect
                                        id="icon"
                                        name="icon"
                                        defaultValue={project.icon ?? ''}
                                    >
                                        <option value="">
                                            {t('projects.none')}
                                        </option>
                                        {icons.map((icon) => (
                                            <option key={icon} value={icon}>
                                                {icon}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </Field>

                                <Field
                                    id="color"
                                    label={t('projects.color')}
                                    error={errors.color}
                                >
                                    <NativeSelect
                                        id="color"
                                        name="color"
                                        defaultValue={project.color ?? ''}
                                    >
                                        <option value="">
                                            {t('projects.none')}
                                        </option>
                                        {colors.map((color) => (
                                            <option key={color} value={color}>
                                                {color}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </Field>

                                <Field
                                    id="progress_mode"
                                    label={t('projects.progress_mode')}
                                    error={errors.progress_mode}
                                >
                                    <NativeSelect
                                        id="progress_mode"
                                        name="progress_mode"
                                        value={progressMode}
                                        onChange={(event) =>
                                            setProgressMode(
                                                event.target
                                                    .value as Project['progressMode'],
                                            )
                                        }
                                    >
                                        <option value="calculated">
                                            {t(
                                                'projects.progress_mode.calculated',
                                            )}
                                        </option>
                                        <option value="manual">
                                            {t('projects.progress_mode.manual')}
                                        </option>
                                    </NativeSelect>
                                </Field>

                                {progressMode === 'manual' && (
                                    <Field
                                        id="manual_progress"
                                        label={t('projects.manual_progress')}
                                        error={errors.manual_progress}
                                    >
                                        <Input
                                            id="manual_progress"
                                            name="manual_progress"
                                            type="number"
                                            min={0}
                                            max={100}
                                            required
                                            defaultValue={
                                                project.manualProgress ?? ''
                                            }
                                        />
                                    </Field>
                                )}
                            </div>

                            <fieldset className="space-y-3">
                                <legend className="font-medium">
                                    {t('projects.modules')}
                                </legend>
                                <p className="text-sm text-muted-foreground">
                                    {t('projects.modules_description')}
                                </p>
                                <input
                                    type="hidden"
                                    name="modules_submitted"
                                    value="1"
                                />
                                <div className="grid gap-2 sm:grid-cols-2">
                                    {moduleKeys.map((key) => (
                                        <label
                                            key={key}
                                            className="flex items-center gap-2 text-sm"
                                        >
                                            <input
                                                type="checkbox"
                                                name="modules[]"
                                                value={key}
                                                defaultChecked={modules.includes(
                                                    key,
                                                )}
                                                className="size-4 accent-primary"
                                            />
                                            {t(`projects.module.${key}`)}
                                        </label>
                                    ))}
                                </div>
                                <InputError message={errors.modules} />
                            </fieldset>

                            <Button
                                disabled={processing}
                                data-test="update-project-button"
                            >
                                {t('common.save')}
                            </Button>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

function Field({
    id,
    label,
    error,
    children,
}: {
    id: string;
    label: string;
    error?: string;
    children: React.ReactNode;
}) {
    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label}</Label>
            {children}
            <InputError message={error} />
        </div>
    );
}

ProjectEdit.layout = {
    breadcrumbs: [{ title: 'projects.settings', href: '' }],
};
