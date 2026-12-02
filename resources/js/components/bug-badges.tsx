import { Bug } from 'lucide-react';
import { useTranslation } from '@/hooks/use-translation';
import { severityClasses } from '@/lib/tasks';
import type { BugSeverity } from '@/lib/tasks';
import { cn } from '@/lib/utils';

export function SeverityBadge({
    severity,
    className,
}: {
    severity: BugSeverity;
    className?: string;
}) {
    const { t } = useTranslation();

    return (
        <span
            className={cn(
                'inline-flex shrink-0 items-center rounded-full px-2 py-0.5 font-display text-label-sm whitespace-nowrap',
                severityClasses[severity],
                className,
            )}
        >
            {t(`bugs.severity.${severity}`)}
        </span>
    );
}

/** Marks a bug among tasks (table, board); announced as "Bug". */
export function BugMarker({ className }: { className?: string }) {
    const { t } = useTranslation();

    return (
        <Bug
            role="img"
            aria-label={t('bugs.bug')}
            className={cn('inline size-3.5 shrink-0 text-coral', className)}
        />
    );
}
