import { useHydrated } from '@/hooks/use-hydrated';
import { useTranslation } from '@/hooks/use-translation';

const DATE_TIME: Intl.DateTimeFormatOptions = {
    dateStyle: 'short',
    timeStyle: 'short',
};

export const DATE_ONLY: Intl.DateTimeFormatOptions = {
    year: 'numeric',
    month: 'numeric',
    day: 'numeric',
};

/**
 * A timestamp in the viewer's locale and timezone. The server cannot know the
 * timezone, so the text appears after hydration (SSR renders an empty <time>),
 * which avoids hydration mismatches. Plain `YYYY-MM-DD` dates don't need this.
 */
export function LocalTime({
    value,
    options = DATE_TIME,
    className,
}: {
    value: string;
    options?: Intl.DateTimeFormatOptions;
    className?: string;
}) {
    const { locale } = useTranslation();
    const hydrated = useHydrated();

    return (
        <time dateTime={value} className={className}>
            {hydrated ? new Date(value).toLocaleString(locale, options) : ''}
        </time>
    );
}
