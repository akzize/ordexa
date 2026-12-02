<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;

class BrowserSessionController extends Controller
{
    /**
     * The user's active sessions, newest first. Session IDs are never exposed.
     *
     * @return list<array{browser: ?string, platform: ?string, ip_address: ?string, is_current: bool, last_active: string}>
     */
    public static function forUser(Request $request): array
    {
        if (config('session.driver') !== 'database') {
            return [];
        }

        $rows = self::table()
            ->where('user_id', $request->user()->getAuthIdentifier())
            ->orderByDesc('last_activity')
            ->get(['id', 'ip_address', 'user_agent', 'last_activity']);

        $sessions = [];

        foreach ($rows as $session) {
            $sessions[] = [
                ...self::describeAgent(is_string($session->user_agent) ? $session->user_agent : null),
                'ip_address' => is_string($session->ip_address) ? $session->ip_address : null,
                'is_current' => $session->id === $request->session()->getId(),
                'last_active' => Carbon::createFromTimestamp((int) $session->last_activity)
                    ->settings(['locale' => app()->getLocale()])
                    ->diffForHumans(),
            ];
        }

        return $sessions;
    }

    /**
     * Sign out every other session: delete their rows, rotate the remember token so
     * "remember me" cookies elsewhere stop working, and rehash the password so the
     * auth.session middleware rejects any session still holding the old hash.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'string', 'current_password'],
        ]);

        $user = $request->user();
        $user->setRememberToken(Str::random(60));
        $user->save();

        Auth::logoutOtherDevices($request->string('password')->value());

        if (config('session.driver') === 'database') {
            self::table()
                ->where('user_id', $user->getAuthIdentifier())
                ->where('id', '!=', $request->session()->getId())
                ->delete();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('toast.sessions_signed_out')]);

        return back();
    }

    private static function table(): Builder
    {
        return DB::connection(config('session.connection'))->table(config('session.table', 'sessions'));
    }

    /**
     * A coarse browser and platform label; the raw user agent stays on the server.
     *
     * @return array{browser: ?string, platform: ?string}
     */
    private static function describeAgent(?string $agent): array
    {
        $agent ??= '';

        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'OPR/') => 'Opera',
            str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Chrome/') => 'Chrome',
            str_contains($agent, 'Safari/') => 'Safari',
            default => null,
        };

        $platform = match (true) {
            str_contains($agent, 'Windows') => 'Windows',
            (bool) preg_match('/iPhone|iPad/', $agent) => 'iOS',
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'Mac OS X') => 'macOS',
            str_contains($agent, 'Linux') => 'Linux',
            default => null,
        };

        return ['browser' => $browser, 'platform' => $platform];
    }
}
