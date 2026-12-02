import { Form } from '@inertiajs/react';
import SocialAccountController from '@/actions/App/Http/Controllers/Auth/SocialAccountController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import { socialProviderLabels } from '@/lib/social';

export default function SocialAccounts({
    providers,
    linked,
    error,
}: {
    providers: string[];
    linked: string[];
    error?: string;
}) {
    const { t } = useTranslation();

    if (providers.length === 0) {
        return null;
    }

    return (
        <div className="space-y-6">
            <Heading
                variant="small"
                title={t('social.title')}
                description={t('social.description')}
            />

            <InputError message={error} />

            <ul className="space-y-3">
                {providers.map((provider) => {
                    const label = socialProviderLabels[provider] ?? provider;
                    const isLinked = linked.includes(provider);

                    return (
                        <li
                            key={provider}
                            className="flex items-center justify-between gap-4"
                        >
                            <div className="text-sm">
                                <p className="font-medium">{label}</p>
                                {isLinked && (
                                    <p className="text-on-mint-container">
                                        {t('social.connected')}
                                    </p>
                                )}
                            </div>

                            {isLinked ? (
                                <Form
                                    {...SocialAccountController.destroy.form({
                                        provider,
                                    })}
                                    options={{ preserveScroll: true }}
                                >
                                    {({ processing }) => (
                                        <Button
                                            variant="secondary"
                                            size="sm"
                                            disabled={processing}
                                            aria-label={`${t('social.disconnect')} ${label}`}
                                        >
                                            {t('social.disconnect')}
                                        </Button>
                                    )}
                                </Form>
                            ) : (
                                <Button variant="outline" size="sm" asChild>
                                    {/* Full page navigation: the provider's consent screen is off-site. */}
                                    <a
                                        href={SocialAccountController.redirect.url(
                                            { provider },
                                        )}
                                        aria-label={`${t('social.connect')} ${label}`}
                                    >
                                        {t('social.connect')}
                                    </a>
                                </Button>
                            )}
                        </li>
                    );
                })}
            </ul>
        </div>
    );
}
