import { Head } from '@inertiajs/react';
import AppearanceTabs from '@/components/appearance-tabs';
import DensityTabs from '@/components/density-tabs';
import Heading from '@/components/heading';
import LanguageSwitcher from '@/components/language-switcher';
import { useTranslation } from '@/hooks/use-translation';
import { edit as editAppearance } from '@/routes/appearance';

export default function Appearance() {
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('appearance.title')} />

            <h1 className="sr-only">{t('appearance.title')}</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title={t('appearance.title')}
                    description={t('appearance.description')}
                />
                <AppearanceTabs />
            </div>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title={t('density.title')}
                    description={t('density.description')}
                />
                <DensityTabs />
            </div>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title={t('language.title')}
                    description={t('language.description')}
                />
                <LanguageSwitcher />
            </div>
        </>
    );
}

Appearance.layout = {
    breadcrumbs: [
        {
            title: 'appearance.title',
            href: editAppearance(),
        },
    ],
};
