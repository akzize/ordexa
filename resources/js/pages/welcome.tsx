import { Head, Link, usePage } from '@inertiajs/react';
import AppLogoIcon from '@/components/app-logo-icon';
import LanguageSwitcher from '@/components/language-switcher';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import { dashboard, login } from '@/routes';

export default function Welcome() {
    const { auth, name } = usePage().props;
    const { t } = useTranslation();

    return (
        <>
            <Head title={name} />
            <main className="flex min-h-svh flex-col items-center justify-center gap-8 bg-background p-6 text-foreground">
                <div className="flex flex-col items-center gap-4 text-center">
                    <AppLogoIcon className="size-12 fill-current" />
                    <h1 className="text-2xl font-semibold">{name}</h1>
                    <p className="max-w-sm text-muted-foreground">
                        {t('welcome.tagline')}
                    </p>
                </div>

                <Button asChild>
                    {auth.user ? (
                        <Link href={dashboard()}>
                            {t('welcome.open_dashboard')}
                        </Link>
                    ) : (
                        <Link href={login()}>{t('common.log_in')}</Link>
                    )}
                </Button>

                <LanguageSwitcher />
            </main>
        </>
    );
}
