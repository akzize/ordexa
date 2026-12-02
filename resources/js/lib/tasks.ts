export type StatusSummary = {
    id: number;
    name: string;
    category: 'todo' | 'in_progress' | 'done';
    color: string;
};

export type TaskSummary = {
    id: number;
    parentId: number | null;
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
