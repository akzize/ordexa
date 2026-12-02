import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    Bug as BugIcon,
    FolderKanban,
    Plus,
    Settings,
} from 'lucide-react';
import type { ReactNode } from 'react';
import ProjectController from '@/actions/App/Modules/Project/Http/Controllers/ProjectController';
import WorkItemController from '@/actions/App/Modules/WorkItem/Http/Controllers/WorkItemController';
import WorkspaceController from '@/actions/App/Modules/Workspace/Http/Controllers/WorkspaceController';
import { SeverityBadge } from '@/components/bug-badges';
import ProjectIcon from '@/components/project-icon';
import { Button } from '@/components/ui/button';
import { useInitials } from '@/hooks/use-initials';
import { useNow } from '@/hooks/use-now';
import { useTranslation } from '@/hooks/use-translation';
import {
    dueState,
    greetingKey,
    pluralKey,
    relativeTime,
} from '@/lib/dashboard';
import type { NavProject } from '@/lib/projects';
import type { BugSeverity, StatusSummary } from '@/lib/tasks';
import { statusCategoryClasses } from '@/lib/tasks';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';

type Summary = { completedThisWeek: number; dueToday: number; overdue: number };

type ActiveProject = Omit<NavProject, 'parentId'> & {
    description: string | null;
    dueDate: string | null;
    progress: number | null;
    taskCount: number;
    openTaskCount: number;
};

type Deadline = {
    id: number;
    title: string;
    dueDate: string;
    status: StatusSummary;
    project: Omit<NavProject, 'parentId'>;
};

type ActivityEntry = {
    id: number;
    kind: string;
    actor: string | null;
    payload: Record<string, string | null>;
    occurredAt: string;
    project: { id: number; name: string };
};

type Props = {
    workspace: { id: number; name: string };
    canUpdate: boolean;
    canCreateProject: boolean;
    summary: Summary;
    activeProjects: ActiveProject[];
    activeProjectCount: number;
    deadlines: Deadline[];
    openBugs: OpenBug[];
    openBugCount: number;
    activity: ActivityEntry[];
};

type OpenBug = {
    id: number;
    title: string;
    severity: BugSeverity;
    status: StatusSummary;
    project: Omit<NavProject, 'parentId'>;
};

const card = 'rounded-xl border border-border bg-card shadow-card';
const pill =
    'inline-flex items-center rounded-full px-2 py-0.5 font-display text-label-sm whitespace-nowrap';

export default function WorkspaceShow({
    workspace,
    canUpdate,
    canCreateProject,
    summary,
    activeProjects,
    activeProjectCount,
    deadlines,
    openBugs,
    openBugCount,
    activity,
}: Props) {
    const { t } = useTranslation();
    const route = { workspace: workspace.id };

    return (
        <>
            <Head title={workspace.name} />
            <div className="mx-auto flex w-full max-w-[1400px] flex-col gap-6 px-4 py-5 lg:px-6">
                <WelcomeBanner
                    summary={summary}
                    actions={
                        <>
                            {canCreateProject && (
                                <Button asChild size="sm">
                                    <Link
                                        href={`${ProjectController.index.url(route)}?new=1`}
                                    >
                                        <Plus aria-hidden="true" />
                                        {t('projects.new')}
                                    </Link>
                                </Button>
                            )}
                            <Button asChild size="sm" variant="outline">
                                <Link href={ProjectController.index(route)}>
                                    <FolderKanban
                                        aria-hidden="true"
                                        className="text-sky"
                                    />
                                    {t('dashboard.all_projects')}
                                </Link>
                            </Button>
                            {canUpdate && (
                                <Button asChild size="sm" variant="outline">
                                    <Link
                                        href={WorkspaceController.edit(route)}
                                    >
                                        <Settings
                                            aria-hidden="true"
                                            className="text-muted-foreground"
                                        />
                                        {t('workspace.settings')}
                                    </Link>
                                </Button>
                            )}
                        </>
                    }
                />

                <section
                    aria-labelledby="active-projects"
                    className="flex flex-col gap-4"
                >
                    <div className="flex items-center justify-between gap-3">
                        <div className="flex items-center gap-2">
                            <h2
                                id="active-projects"
                                className="text-headline-md"
                            >
                                {t('dashboard.active_projects')}
                            </h2>
                            <span className="rounded-full bg-muted px-2 py-0.5 font-mono text-mono-sm text-muted-foreground tabular-nums">
                                {t('dashboard.active_count', {
                                    count: activeProjectCount,
                                })}
                            </span>
                        </div>
                        <Button asChild size="sm" variant="ghost">
                            <Link
                                href={ProjectController.index(route)}
                                className="text-muted-foreground"
                            >
                                {t('dashboard.view_all')}
                                <ArrowRight aria-hidden="true" />
                            </Link>
                        </Button>
                    </div>

                    {activeProjects.length === 0 ? (
                        <p
                            className={cn(
                                card,
                                'p-5 text-body-md text-muted-foreground',
                            )}
                        >
                            {t('dashboard.no_active_projects')}
                        </p>
                    ) : (
                        <ul className="grid grid-cols-1 items-stretch gap-5 md:grid-cols-2 xl:grid-cols-3">
                            {activeProjects.map((project) => (
                                <li key={project.id}>
                                    <ProjectCard
                                        workspace={workspace.id}
                                        project={project}
                                    />
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <div className="grid grid-cols-1 items-start gap-5 lg:grid-cols-12">
                    <div className="flex flex-col gap-5 lg:col-span-7">
                        <Deadlines
                            workspace={workspace.id}
                            deadlines={deadlines}
                            summary={summary}
                        />
                        <OpenBugs
                            workspace={workspace.id}
                            bugs={openBugs}
                            count={openBugCount}
                        />
                    </div>
                    <RecentActivity
                        activity={activity}
                        className="lg:col-span-5"
                    />
                </div>
            </div>
        </>
    );
}

function WelcomeBanner({
    summary,
    actions,
}: {
    summary: Summary;
    actions: ReactNode;
}) {
    const { t, locale } = useTranslation();
    const { auth } = usePage().props;
    const now = useNow();
    const firstName = auth.user?.name.trim().split(/\s+/u)[0] ?? '';
    // A non-breaking space keeps the pill's height until the client knows the date.
    const today = now
        ? now.toLocaleDateString(locale, {
              weekday: 'long',
              day: 'numeric',
              month: 'long',
          })
        : ' ';

    const sentence = (key: string, count: number) =>
        t(pluralKey(locale, key, count), { count });
    const lines = [
        sentence('dashboard.summary.completed', summary.completedThisWeek),
        summary.dueToday > 0 &&
            sentence('dashboard.summary.due_today', summary.dueToday),
        summary.overdue > 0 &&
            sentence('dashboard.summary.overdue', summary.overdue),
        summary.dueToday === 0 &&
            summary.overdue === 0 &&
            t('dashboard.summary.clear'),
    ].filter(Boolean);

    return (
        <section
            className={cn(
                card,
                'flex flex-col items-start justify-between gap-5 p-5 md:flex-row md:items-center lg:p-6',
            )}
        >
            <div className="flex w-full max-w-2xl flex-col gap-3">
                <div className="flex items-center justify-between gap-2">
                    <span className="inline-flex items-center gap-2 rounded-full bg-primary-container px-3 py-1 text-on-primary-container">
                        <span
                            aria-hidden="true"
                            className="size-2 rounded-full bg-mint"
                        />
                        <span className="font-display text-label-sm first-letter:uppercase">
                            {today}
                        </span>
                    </span>
                    <DoodleBadge className="h-9 w-12 shrink-0 sm:hidden" />
                </div>
                <h1 className="text-display-lg-mobile text-balance md:text-display-lg">
                    {t(
                        now
                            ? greetingKey(now.getHours())
                            : 'dashboard.greeting.neutral',
                        { name: firstName },
                    )}
                </h1>
                <p className="text-body-md text-pretty text-muted-foreground md:text-body-lg">
                    {lines.join(' ')}
                </p>
                <div className="grid grid-cols-2 gap-2 pt-1 sm:flex sm:flex-wrap [&>a]:justify-center">
                    {actions}
                </div>
            </div>
            <Doodle className="hidden h-40 w-56 shrink-0 sm:block" />
        </section>
    );
}

function ProjectCard({
    workspace,
    project,
}: {
    workspace: number;
    project: ActiveProject;
}) {
    const { t, locale } = useTranslation();
    const now = useNow();
    const due = project.dueDate && now ? dueState(project.dueDate, now) : null;

    return (
        <Link
            href={ProjectController.show({ workspace, project: project.id })}
            className={cn(
                card,
                'flex h-full flex-col justify-between gap-4 p-5 outline-none',
                'transition-[translate,box-shadow,border-color] duration-180 ease-hover-lift',
                'hover:-translate-y-0.5 hover:border-lavender hover:shadow-lift focus-visible:ring-2 focus-visible:ring-ring',
            )}
        >
            <div className="flex flex-col gap-3">
                <div className="flex items-start justify-between gap-2">
                    <div className="flex min-w-0 items-center gap-3">
                        <ProjectIcon
                            icon={project.icon}
                            color={project.color}
                            className="size-10 rounded-lg [&>svg]:size-5"
                        />
                        <h3 className="truncate text-title-lg">
                            {project.name}
                        </h3>
                    </div>
                    {project.dueDate && (
                        <span
                            className={cn(
                                pill,
                                due === 'overdue'
                                    ? 'bg-coral-container text-on-coral-container'
                                    : 'bg-amber-container text-on-amber-container',
                            )}
                        >
                            {t('dashboard.due_on', {
                                date: new Date(
                                    `${project.dueDate}T00:00:00`,
                                ).toLocaleDateString(locale, {
                                    day: 'numeric',
                                    month: 'short',
                                }),
                            })}
                        </span>
                    )}
                </div>
                {project.description && (
                    <p className="line-clamp-2 text-body-md text-muted-foreground">
                        {project.description}
                    </p>
                )}
            </div>

            <div className="flex flex-col gap-2">
                <div className="flex items-center justify-between">
                    <span className="font-display text-label-sm text-muted-foreground">
                        {t('projects.progress')}
                    </span>
                    <span className="font-mono text-mono-sm tabular-nums">
                        {project.progress === null
                            ? '—'
                            : `${project.progress}%`}
                    </span>
                </div>
                <div
                    role="progressbar"
                    aria-label={t('projects.progress')}
                    aria-valuemin={0}
                    aria-valuemax={100}
                    aria-valuenow={project.progress ?? undefined}
                    className="h-2 w-full overflow-hidden rounded-full bg-muted"
                >
                    <div
                        className="h-full rounded-full bg-primary"
                        style={{ width: `${project.progress ?? 0}%` }}
                    />
                </div>
                <span className="pt-1 font-mono text-mono-sm text-muted-foreground tabular-nums">
                    {project.taskCount === 0
                        ? t('projects.no_progress')
                        : t('dashboard.task_counts', {
                              open: project.openTaskCount,
                              total: project.taskCount,
                          })}
                </span>
            </div>
        </Link>
    );
}

function Deadlines({
    workspace,
    deadlines,
    summary,
    className,
}: {
    workspace: number;
    deadlines: Deadline[];
    summary: Summary;
    className?: string;
}) {
    const { t, locale } = useTranslation();
    const now = useNow();

    const dueLabel = (date: string) => {
        // Until the client clock is known, show the plain date.
        const state = now ? dueState(date, now) : 'upcoming';
        const formatted = new Date(`${date}T00:00:00`).toLocaleDateString(
            locale,
            { day: 'numeric', month: 'short' },
        );

        return {
            state,
            label:
                state === 'today' || state === 'tomorrow'
                    ? t(`dashboard.due.${state}`)
                    : formatted,
        };
    };

    return (
        <article
            aria-labelledby="deadlines"
            className={cn(card, 'flex flex-col gap-3 p-5', className)}
        >
            <header className="flex flex-wrap items-center gap-2">
                <h2 id="deadlines" className="text-title-lg">
                    {t('dashboard.deadlines')}
                </h2>
                {summary.overdue > 0 && (
                    <span
                        className={cn(
                            pill,
                            'bg-coral-container text-on-coral-container',
                        )}
                    >
                        {t('dashboard.overdue_count', {
                            count: summary.overdue,
                        })}
                    </span>
                )}
                {summary.dueToday > 0 && (
                    <span
                        className={cn(
                            pill,
                            'bg-amber-container text-on-amber-container',
                        )}
                    >
                        {t('dashboard.due_today_count', {
                            count: summary.dueToday,
                        })}
                    </span>
                )}
            </header>

            {deadlines.length === 0 ? (
                <p className="text-body-md text-muted-foreground">
                    {t('dashboard.no_deadlines')}
                </p>
            ) : (
                <ul className="divide-y divide-border">
                    {deadlines.map((item) => {
                        const due = dueLabel(item.dueDate);

                        return (
                            <li key={item.id}>
                                <Link
                                    href={WorkItemController.show({
                                        workspace,
                                        project: item.project.id,
                                        item: item.id,
                                    })}
                                    className="group flex items-center justify-between gap-3 rounded-md py-3 outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                >
                                    <span className="flex min-w-0 items-center gap-3">
                                        <ProjectIcon
                                            icon={item.project.icon}
                                            color={item.project.color}
                                            className="size-6 rounded-sm [&>svg]:size-3.5"
                                        />
                                        <span className="min-w-0">
                                            <span className="block truncate font-display text-label-md group-hover:text-primary">
                                                {item.title}
                                            </span>
                                            <span className="block truncate font-mono text-mono-sm text-muted-foreground">
                                                {item.project.name}
                                            </span>
                                        </span>
                                    </span>
                                    <span className="flex shrink-0 items-center gap-2">
                                        <span
                                            className={cn(
                                                pill,
                                                'hidden sm:inline-flex',
                                                statusCategoryClasses[
                                                    item.status.category
                                                ],
                                            )}
                                        >
                                            {item.status.name}
                                        </span>
                                        <span
                                            className={cn(
                                                'font-mono text-mono-sm tabular-nums',
                                                due.state === 'overdue' ||
                                                    due.state === 'today'
                                                    ? 'text-on-coral-container'
                                                    : 'text-muted-foreground',
                                            )}
                                        >
                                            {due.state === 'overdue' && (
                                                <span className="sr-only">
                                                    {t('dashboard.due.overdue')}
                                                    {': '}
                                                </span>
                                            )}
                                            {due.label}
                                        </span>
                                    </span>
                                </Link>
                            </li>
                        );
                    })}
                </ul>
            )}
        </article>
    );
}

/** Unresolved bugs across the workspace, most severe first (Stitch "Open bugs"). */
function OpenBugs({
    workspace,
    bugs,
    count,
}: {
    workspace: number;
    bugs: OpenBug[];
    count: number;
}) {
    const { t } = useTranslation();

    return (
        <article
            aria-labelledby="open-bugs"
            className={cn(card, 'flex flex-col gap-3 p-5')}
        >
            <header className="flex items-center gap-2">
                <BugIcon aria-hidden="true" className="size-5 text-coral" />
                <h2 id="open-bugs" className="text-title-lg">
                    {t('dashboard.open_bugs')}
                </h2>
                {count > 0 && (
                    <span
                        className={cn(
                            pill,
                            'bg-coral-container font-mono text-mono-sm text-on-coral-container tabular-nums',
                        )}
                    >
                        {t('dashboard.open_count', { count })}
                    </span>
                )}
            </header>

            {bugs.length === 0 ? (
                <p className="text-body-md text-muted-foreground">
                    {t('dashboard.no_open_bugs')}
                </p>
            ) : (
                <ul className="flex flex-col gap-2">
                    {bugs.map((bug) => (
                        <li key={bug.id}>
                            <Link
                                href={WorkItemController.show({
                                    workspace,
                                    project: bug.project.id,
                                    item: bug.id,
                                })}
                                className="flex items-center justify-between gap-3 rounded-lg border border-transparent bg-muted/60 p-3 outline-none hover:border-border hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring"
                            >
                                <span className="min-w-0">
                                    <span className="block truncate text-body-md">
                                        {bug.title}
                                    </span>
                                    <span className="block truncate font-mono text-mono-sm text-muted-foreground">
                                        {bug.project.name} · {bug.status.name}
                                    </span>
                                </span>
                                <SeverityBadge severity={bug.severity} />
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </article>
    );
}

function RecentActivity({
    activity,
    className,
}: {
    activity: ActivityEntry[];
    className?: string;
}) {
    const { t, locale } = useTranslation();
    const getInitials = useInitials();
    const now = useNow();

    return (
        <article
            aria-labelledby="recent-activity"
            className={cn(card, 'flex flex-col gap-4 p-5', className)}
        >
            <h2 id="recent-activity" className="text-title-lg">
                {t('activity.title')}
            </h2>

            {activity.length === 0 ? (
                <p className="text-body-md text-muted-foreground">
                    {t('activity.empty')}
                </p>
            ) : (
                <ol className="flex flex-col gap-4">
                    {activity.map((entry) => {
                        const actor = entry.actor ?? t('activity.someone');

                        return (
                            <li
                                key={entry.id}
                                className="flex items-start gap-3"
                            >
                                <span
                                    aria-hidden="true"
                                    className="mt-0.5 inline-flex size-7 shrink-0 items-center justify-center rounded-full bg-primary-container font-display text-label-sm text-on-primary-container"
                                >
                                    {getInitials(actor)}
                                </span>
                                <div className="min-w-0 flex-1">
                                    <p className="text-body-sm">
                                        {t(`activity.${entry.kind}`, {
                                            actor,
                                            title: entry.payload.title ?? '',
                                            from: entry.payload.from ?? '',
                                            to: entry.payload.to ?? '',
                                        })}
                                    </p>
                                    <p className="truncate font-mono text-mono-sm text-muted-foreground">
                                        {now && (
                                            <>
                                                <time
                                                    dateTime={entry.occurredAt}
                                                >
                                                    {relativeTime(
                                                        entry.occurredAt,
                                                        now,
                                                        locale,
                                                    )}
                                                </time>
                                                {' · '}
                                            </>
                                        )}
                                        {entry.project.name}
                                    </p>
                                </div>
                            </li>
                        );
                    })}
                </ol>
            )}
        </article>
    );
}

/** Notebook doodle from the Stitch dashboard, drawn with theme tokens so it follows dark mode. */
function Doodle({ className }: { className?: string }) {
    return (
        <svg
            viewBox="0 0 240 170"
            fill="none"
            aria-hidden="true"
            className={className}
        >
            <circle
                cx="176"
                cy="52"
                r="34"
                className="fill-primary-container"
            />
            <rect
                x="34"
                y="96"
                width="44"
                height="44"
                rx="12"
                transform="rotate(-10 34 96)"
                className="fill-mint-container"
            />
            <circle cx="64" cy="40" r="10" className="fill-amber-container" />
            <rect
                x="74"
                y="34"
                width="92"
                height="112"
                rx="12"
                strokeWidth="2.2"
                className="fill-card stroke-foreground"
            />
            <path
                d="M92 60H148"
                strokeWidth="3"
                strokeLinecap="round"
                className="stroke-lavender"
            />
            <path
                d="M92 78H136"
                strokeWidth="2.5"
                strokeLinecap="round"
                className="stroke-border"
            />
            <path
                d="M92 94H142"
                strokeWidth="2.5"
                strokeLinecap="round"
                className="stroke-border"
            />
            <circle
                cx="154"
                cy="116"
                r="18"
                strokeWidth="2.2"
                className="fill-mint stroke-foreground"
            />
            <path
                d="M146 116L152 122L163 110"
                stroke="#14121B"
                strokeWidth="2.4"
                strokeLinecap="round"
                strokeLinejoin="round"
            />
            <g transform="translate(166 56) rotate(28)">
                <rect
                    width="14"
                    height="54"
                    rx="4"
                    strokeWidth="2"
                    className="fill-amber stroke-foreground"
                />
                <path
                    d="M2 54L7 65L12 54H2Z"
                    strokeWidth="2"
                    strokeLinejoin="round"
                    className="fill-coral-container stroke-foreground"
                />
            </g>
            <path
                d="M44 68L47 75L54 78L47 81L44 88L41 81L34 78L41 75L44 68Z"
                className="fill-coral"
            />
            <path
                d="M204 114L206 119L211 121L206 123L204 128L202 123L197 121L202 119L204 114Z"
                className="fill-brand"
            />
        </svg>
    );
}

/** Compact doodle shown in the banner on small screens. */
function DoodleBadge({ className }: { className?: string }) {
    return (
        <svg
            viewBox="0 0 64 48"
            fill="none"
            aria-hidden="true"
            className={className}
        >
            <circle cx="44" cy="18" r="14" className="fill-primary-container" />
            <rect
                x="14"
                y="10"
                width="28"
                height="32"
                rx="6"
                strokeWidth="1.8"
                className="fill-card stroke-foreground"
            />
            <path
                d="M21 20H35"
                strokeWidth="2.2"
                strokeLinecap="round"
                className="stroke-lavender"
            />
            <circle
                cx="40"
                cy="34"
                r="8"
                strokeWidth="1.8"
                className="fill-mint stroke-foreground"
            />
            <path
                d="M36.5 34L39 36.5L43.5 31.5"
                stroke="#14121B"
                strokeWidth="1.8"
                strokeLinecap="round"
                strokeLinejoin="round"
            />
        </svg>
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
