import { usePage } from '@inertiajs/react';
import { useCallback } from 'react';

export type TranslationReplacements = Record<string, string | number>;

/**
 * Look up a key in lang/{locale}.json (shared by HandleInertiaRequests).
 * Missing keys render as the key itself so gaps are visible. `:name`
 * placeholders follow Laravel's convention.
 */
export function translate(
    translations: Record<string, string>,
    key: string,
    replacements: TranslationReplacements = {},
): string {
    let value = translations[key] ?? key;

    // Longest names first so `:name` never clobbers `:names`.
    const names = Object.keys(replacements).sort((a, b) => b.length - a.length);

    for (const name of names) {
        value = value.replaceAll(`:${name}`, String(replacements[name]));
    }

    return value;
}

export function useTranslation() {
    const { locale, locales, translations } = usePage().props;

    const t = useCallback(
        (key: string, replacements?: TranslationReplacements) =>
            translate(translations, key, replacements),
        [translations],
    );

    return { t, locale, locales };
}
