<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shares the theme and density cookies (set client-side, unencrypted) with the root
 * view so the first paint already matches the user's choice. Values are allowlisted.
 */
class HandleAppearance
{
    public const APPEARANCES = ['light', 'dark', 'system'];

    public const DENSITIES = ['comfortable', 'compact'];

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        View::share('appearance', $this->allowed($request->cookie('appearance'), self::APPEARANCES, 'system'));
        View::share('density', $this->allowed($request->cookie('density'), self::DENSITIES, 'comfortable'));

        return $next($request);
    }

    /**
     * @param  list<string>  $allowed
     */
    private function allowed(mixed $value, array $allowed, string $default): string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : $default;
    }
}
