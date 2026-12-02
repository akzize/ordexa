import { Form } from '@inertiajs/react';
import { Monitor } from 'lucide-react';
import { useRef } from 'react';
import BrowserSessionController from '@/actions/App/Http/Controllers/Settings/BrowserSessionController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/hooks/use-translation';

export type BrowserSession = {
    browser: string | null;
    platform: string | null;
    ip_address: string | null;
    is_current: boolean;
    last_active: string;
};

export default function BrowserSessions({
    sessions,
}: {
    sessions: BrowserSession[];
}) {
    const passwordInput = useRef<HTMLInputElement>(null);
    const { t } = useTranslation();

    return (
        <div className="space-y-6">
            <Heading
                variant="small"
                title={t('sessions.title')}
                description={t('sessions.description')}
            />

            {sessions.length > 0 && (
                <ul className="space-y-4">
                    {sessions.map((session, index) => (
                        <li key={index} className="flex items-center gap-3">
                            <Monitor
                                className="size-6 shrink-0 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <div className="text-sm">
                                <p>
                                    {[session.platform, session.browser]
                                        .filter(Boolean)
                                        .join(' · ') || t('sessions.unknown')}
                                </p>
                                <p className="text-muted-foreground">
                                    {session.ip_address}
                                    {session.ip_address && ' · '}
                                    {session.is_current ? (
                                        <span className="font-medium text-on-mint-container">
                                            {t('sessions.this_device')}
                                        </span>
                                    ) : (
                                        t('sessions.last_active', {
                                            time: session.last_active,
                                        })
                                    )}
                                </p>
                            </div>
                        </li>
                    ))}
                </ul>
            )}

            <Dialog>
                <DialogTrigger asChild>
                    <Button data-test="sign-out-other-sessions-button">
                        {t('sessions.sign_out_others')}
                    </Button>
                </DialogTrigger>
                <DialogContent>
                    <DialogTitle>{t('sessions.sign_out_others')}</DialogTitle>
                    <DialogDescription>
                        {t('sessions.confirm_description')}
                    </DialogDescription>

                    <Form
                        {...BrowserSessionController.destroy.form()}
                        options={{ preserveScroll: true }}
                        onError={() => passwordInput.current?.focus()}
                        resetOnSuccess
                        className="space-y-6"
                    >
                        {({ resetAndClearErrors, processing, errors }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label
                                        htmlFor="sessions-password"
                                        className="sr-only"
                                    >
                                        {t('common.password')}
                                    </Label>
                                    <PasswordInput
                                        id="sessions-password"
                                        name="password"
                                        ref={passwordInput}
                                        placeholder={t('common.password')}
                                        autoComplete="current-password"
                                    />
                                    <InputError message={errors.password} />
                                </div>

                                <DialogFooter className="gap-2">
                                    <DialogClose asChild>
                                        <Button
                                            variant="secondary"
                                            onClick={() =>
                                                resetAndClearErrors()
                                            }
                                        >
                                            {t('common.cancel')}
                                        </Button>
                                    </DialogClose>
                                    <Button
                                        type="submit"
                                        disabled={processing}
                                        data-test="confirm-sign-out-other-sessions-button"
                                    >
                                        {t('sessions.sign_out_others')}
                                    </Button>
                                </DialogFooter>
                            </>
                        )}
                    </Form>
                </DialogContent>
            </Dialog>
        </div>
    );
}
