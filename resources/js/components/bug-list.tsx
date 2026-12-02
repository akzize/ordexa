import { Form, Link } from '@inertiajs/react';
import WorkItemController from '@/actions/App/Modules/WorkItem/Http/Controllers/WorkItemController';
import { SeverityBadge } from '@/components/bug-badges';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTranslation } from '@/hooks/use-translation';
import { statusCategoryClasses } from '@/lib/tasks';
import type { BugSeverity, TaskSummary } from '@/lib/tasks';
import { cn } from '@/lib/utils';

type Route = { workspace: number; project: number };

/** A project's bugs with a quick "report bug" form (title and severity). */
export function BugList({
    route,
    bugs,
    severities,
    canCreate,
}: {
    route: Route;
    bugs: TaskSummary[];
    severities: BugSeverity[];
    canCreate: boolean;
}) {
    const { t } = useTranslation();

    return (
        <div className="space-y-3">
            {bugs.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    {t('bugs.empty')}
                </p>
            ) : (
                <ul className="divide-y rounded-lg border">
                    {bugs.map((bug) => (
                        <li
                            key={bug.id}
                            className="flex items-center gap-3 px-3 py-2"
                        >
                            {bug.severity && (
                                <SeverityBadge severity={bug.severity} />
                            )}
                            <Link
                                href={WorkItemController.show({
                                    ...route,
                                    item: bug.id,
                                })}
                                className={cn(
                                    'min-w-0 flex-1 truncate hover:underline',
                                    bug.status.category === 'done' &&
                                        'text-muted-foreground line-through',
                                )}
                            >
                                {bug.title}
                            </Link>
                            <span
                                className={cn(
                                    'shrink-0 rounded px-2 py-0.5 text-xs font-medium',
                                    statusCategoryClasses[bug.status.category],
                                )}
                            >
                                {bug.status.name}
                            </span>
                        </li>
                    ))}
                </ul>
            )}

            {canCreate && (
                <Form
                    {...WorkItemController.storeBug.form(route)}
                    resetOnSuccess
                    options={{ preserveScroll: true }}
                    className="flex flex-wrap gap-2"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="min-w-48 flex-1">
                                <Input
                                    name="title"
                                    aria-label={t('bugs.new_placeholder')}
                                    placeholder={t('bugs.new_placeholder')}
                                    required
                                    maxLength={255}
                                />
                                <InputError message={errors.title} />
                            </div>
                            <NativeSelect
                                name="severity"
                                aria-label={t('bugs.severity')}
                                defaultValue="minor"
                                className="w-auto"
                            >
                                {severities.map((severity) => (
                                    <option key={severity} value={severity}>
                                        {t(`bugs.severity.${severity}`)}
                                    </option>
                                ))}
                            </NativeSelect>
                            <Button
                                variant="outline"
                                disabled={processing}
                                data-test="report-bug-button"
                            >
                                {t('bugs.report')}
                            </Button>
                        </>
                    )}
                </Form>
            )}
        </div>
    );
}
