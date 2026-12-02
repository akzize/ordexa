export type BugSeverity = 'critical' | 'major' | 'minor' | 'trivial';

/** Bug-only fields (BugDetail::summary on the server). */
export type BugDetails = {
    severity: BugSeverity;
    steps: string | null;
    expected: string | null;
    actual: string | null;
    affectedVersion: string | null;
    environment: string | null;
    resolution: string | null;
    resolvedAt: string | null;
};

/** Severity badge classes; coral for urgent bugs per the design system. */
export const severityClasses: Record<BugSeverity, string> = {
    critical: 'bg-coral-container text-on-coral-container',
    major: 'bg-amber-container text-on-amber-container',
    minor: 'bg-secondary text-secondary-foreground',
    trivial: 'bg-muted text-muted-foreground',
};

export type StatusSummary = {
    id: number;
    name: string;
    category: 'todo' | 'in_progress' | 'done';
    color: string;
};

export type TaskSummary = {
    id: number;
    parentId: number | null;
    type: 'task' | 'bug';
    /** Set for bugs only. */
    severity: BugSeverity | null;
    title: string;
    status: StatusSummary;
    priority: string;
    category: string;
    dueDate: string | null;
    estimatedMinutes: number | null;
    completedAt: string | null;
    deletedAt: string | null;
};

export type HistoryEntry = {
    id: number;
    field: string;
    from: unknown;
    to: unknown;
    actor: string | null;
    occurredAt: string;
};

type Translate = (key: string) => string;

/**
 * Renders a history snapshot value (see SaveWorkItem::snapshot) for display.
 */
export function formatHistoryValue(
    field: string,
    value: unknown,
    t: Translate,
    formatDate: (date: string) => string,
): string {
    // Status and parent snapshots are objects; everything else is a scalar.
    if (typeof value === 'object' && value !== null) {
        const snapshot = value as { name?: string; title?: string };

        return snapshot.name ?? snapshot.title ?? t('tasks.empty_value');
    }

    if (typeof value !== 'string' && typeof value !== 'number') {
        return t('tasks.empty_value');
    }

    const text = String(value);

    if (text === '') {
        return t('tasks.empty_value');
    }

    switch (field) {
        case 'priority':
            return t(`tasks.priority.${text}`);
        case 'category':
            return t(`tasks.category.${text}`);
        case 'severity':
            return t(`bugs.severity.${text}`);
        case 'due_at':
            return formatDate(text);
        case 'estimated_minutes':
            return `${text} min`;
        default:
            return text;
    }
}

/** Badge classes per status category; full class names so Tailwind generates them. */
export const statusCategoryClasses: Record<StatusSummary['category'], string> =
    {
        // Playful Violet semantics: neutral to do, sky in progress, mint done.
        todo: 'bg-secondary text-secondary-foreground',
        in_progress: 'bg-sky-container text-on-sky-container',
        done: 'bg-mint-container text-on-mint-container',
    };
