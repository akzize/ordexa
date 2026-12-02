export type DueState = 'overdue' | 'today' | 'tomorrow' | 'upcoming';

const DAY_MS = 86_400_000;

/** Translation key for the welcome greeting at the given local hour. */
export function greetingKey(hour: number): string {
    if (hour >= 5 && hour < 12) {
        return 'dashboard.greeting.morning';
    }

    if (hour >= 12 && hour < 18) {
        return 'dashboard.greeting.afternoon';
    }

    return 'dashboard.greeting.evening';
}

/** Where a `YYYY-MM-DD` due date falls relative to the local calendar day of `now`. */
export function dueState(dueDate: string, now: Date): DueState {
    const today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
    const due = new Date(`${dueDate}T00:00:00`);
    const days = Math.round((due.getTime() - today.getTime()) / DAY_MS);

    if (days < 0) {
        return 'overdue';
    }

    if (days === 0) {
        return 'today';
    }

    return days === 1 ? 'tomorrow' : 'upcoming';
}

/**
 * `key_one` or `key_other` by the locale's plural rules (French treats 0 as
 * singular, English does not), so sentences agree with their count.
 */
export function pluralKey(locale: string, key: string, count: number): string {
    const category = new Intl.PluralRules(locale).select(count);

    return `${key}_${category === 'one' ? 'one' : 'other'}`;
}

/** "5 minutes ago", "yesterday"…; dates older than a month are shown as dates. */
export function relativeTime(iso: string, now: Date, locale: string): string {
    const then = new Date(iso);
    const seconds = Math.round((then.getTime() - now.getTime()) / 1000);
    const format = new Intl.RelativeTimeFormat(locale, { numeric: 'auto' });
    const elapsed = Math.abs(seconds);

    if (elapsed < 60) {
        return format.format(0, 'second');
    }

    if (elapsed < 3600) {
        return format.format(Math.round(seconds / 60), 'minute');
    }

    if (elapsed < DAY_MS / 1000) {
        return format.format(Math.round(seconds / 3600), 'hour');
    }

    if (elapsed < 30 * (DAY_MS / 1000)) {
        return format.format(Math.round(seconds / 86_400), 'day');
    }

    return then.toLocaleDateString(locale);
}
