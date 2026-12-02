import { Form, Head } from '@inertiajs/react';
import WorkspaceController from '@/actions/App/Modules/Workspace/Http/Controllers/WorkspaceController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/hooks/use-translation';
import { dashboard } from '@/routes';

type Props = {
    workspace: { id: number; name: string };
};

export default function WorkspaceSettings({ workspace }: Props) {
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('workspace.settings')} />
            <div className="max-w-xl space-y-6 p-4">
                <Heading
                    title={t('workspace.settings')}
                    description={t('workspace.settings_description')}
                />

                <Form
                    {...WorkspaceController.update.form({
                        workspace: workspace.id,
                    })}
                    options={{ preserveScroll: true }}
                    className="space-y-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="name">
                                    {t('workspace.name')}
                                </Label>
                                <Input
                                    id="name"
                                    name="name"
                                    defaultValue={workspace.name}
                                    required
                                    maxLength={255}
                                />
                                <InputError message={errors.name} />
                            </div>

                            <Button
                                disabled={processing}
                                data-test="update-workspace-button"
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

WorkspaceSettings.layout = {
    breadcrumbs: [
        {
            title: 'nav.dashboard',
            href: dashboard(),
        },
        {
            title: 'workspace.settings',
            href: '',
        },
    ],
};
