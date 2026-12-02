<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\SocialAccount;
use App\Modules\Audit\Models\AuditLog;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;

/**
 * Google/GitHub sign-in. Registration is private, so a provider identity never creates
 * an account and is never matched by email: the signed-in owner links it explicitly
 * (after confirming their password), and only linked identities can sign in.
 */
class SocialAccountController extends Controller
{
    private const LABELS = ['github' => 'GitHub', 'google' => 'Google'];

    public function redirect(Request $request, string $provider): SymfonyRedirect
    {
        $this->ensureEnabled($provider);

        if ($request->user() && ! $this->passwordRecentlyConfirmed($request)) {
            return redirect()->guest(route('password.confirm'));
        }

        $request->session()->put('social.intent', $request->user() ? 'link' : 'login');

        return Socialite::driver($provider)->redirect();
    }

    public function callback(Request $request, string $provider): RedirectResponse
    {
        $this->ensureEnabled($provider);

        $intent = $request->session()->pull('social.intent');
        $label = self::LABELS[$provider];

        try {
            $providerUserId = (string) Socialite::driver($provider)->user()->getId();
        } catch (InvalidStateException|GuzzleException) {
            return $this->failed($request, __('social.failed', ['provider' => $label]));
        }

        $user = $request->user();

        if ($intent === 'link' && $user) {
            $linkedUserId = SocialAccount::query()
                ->where('provider', $provider)
                ->where('provider_user_id', $providerUserId)
                ->value('user_id');

            if ($linkedUserId !== null && $linkedUserId !== $user->id) {
                return $this->failed($request, __('social.already_linked', ['provider' => $label]));
            }

            $account = $user->socialAccounts()->updateOrCreate(
                ['provider' => $provider],
                ['provider_user_id' => $providerUserId],
            );

            AuditLog::record('social.linked', $user, target: $account, metadata: ['provider' => $provider]);

            Inertia::flash('toast', ['type' => 'success', 'message' => __('toast.social_linked', ['provider' => $label])]);

            return redirect()->route('security.edit');
        }

        if ($intent === 'login' && ! $user) {
            $account = SocialAccount::query()
                ->with('user')
                ->where('provider', $provider)
                ->where('provider_user_id', $providerUserId)
                ->first();

            if (! $account) {
                return $this->failed($request, __('social.not_linked', ['provider' => $label]));
            }

            Auth::login($account->user);
            $request->session()->regenerate();

            return redirect()->intended(route('dashboard', absolute: false));
        }

        return $this->failed($request, __('social.failed', ['provider' => $label]));
    }

    public function destroy(Request $request, string $provider): RedirectResponse
    {
        abort_unless(in_array($provider, SocialAccount::PROVIDERS, true), 404);

        if ($request->user()->socialAccounts()->where('provider', $provider)->delete() > 0) {
            AuditLog::record('social.unlinked', $request->user(), metadata: ['provider' => $provider]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('toast.social_unlinked', ['provider' => self::LABELS[$provider]])]);

        return back();
    }

    private function ensureEnabled(string $provider): void
    {
        abort_unless(in_array($provider, SocialAccount::enabledProviders(), true), 404);
    }

    private function passwordRecentlyConfirmed(Request $request): bool
    {
        $confirmedAt = (int) $request->session()->get('auth.password_confirmed_at', 0);

        return time() - $confirmedAt < (int) config('auth.password_timeout', 10800);
    }

    private function failed(Request $request, string $message): RedirectResponse
    {
        return redirect()
            ->route($request->user() ? 'security.edit' : 'login')
            ->withErrors(['social' => $message]);
    }
}
