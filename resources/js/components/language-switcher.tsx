import { router } from '@inertiajs/react';
import OptionTabs from '@/components/option-tabs';
import { useTranslation } from '@/hooks/use-translation';
import { update } from '@/routes/locale';

export default function LanguageSwitcher({
    className,
}: {
    className?: string;
}) {
    const { t, locale, locales } = useTranslation();

    return (
        <OptionTabs
            label={t('language.title')}
            value={locale}
            className={className}
            onChange={(value) =>
                router.put(
                    update.url(),
                    { locale: value },
                    { preserveScroll: true },
                )
            }
            options={locales.map((value) => ({
                value,
                lang: value,
                label: t(`language.${value}`),
            }))}
        />
    );
}
