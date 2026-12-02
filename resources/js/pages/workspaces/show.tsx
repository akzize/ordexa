import { Head, Link } from '@inertiajs/react';
import { Settings } from 'lucide-react';
import ProjectController from '@/actions/App/Modules/Project/Http/Controllers/ProjectController';
import WorkspaceController from '@/actions/App/Modules/Workspace/Http/Controllers/WorkspaceController';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import { dashboard } from '@/routes';

type Props = {
    workspace: { id: number; name: string };
    canUpdate: boolean;
};

export default function WorkspaceShow({ workspace, canUpdate }: Props) {
    const { t } = useTranslation();

    return (
        <>
            <Head title={workspace.name} />
            <div className="flex flex-col gap-6 p-4">
                <div className="flex items-start justify-between gap-4">
                    <Heading
                        title={workspace.name}
                        description={t('workspace.empty')}
                    />
                    <Button size="sm" asChild>
                        <Link
                            href={ProjectController.index({
                                workspace: workspace.id,
                            })}
                        >
                            {t('projects.title')}
                        </Link>
                    </Button>
                    {canUpdate && (
                        <Button variant="outline" size="sm" asChild>
                            <Link
                                href={WorkspaceController.edit({
                                    workspace: workspace.id,
                                })}
                            >
                                <Settings aria-hidden="true" />
                                {t('workspace.settings')}
                            </Link>
                        </Button>
                    )}
                </div>
            </div>
        </>
    );
}

WorkspaceShow.layout = {
    breadcrumbs: [
        {
            title: 'nav.dashboard',
            href: dashboard(),
        },
    ],
};
