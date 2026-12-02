<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    /**
     * Resolve the locale from the locale cookie, then Accept-Language, then the app default.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var list<string> $supported */
        $supported = config('app.supported_locales');
        $locale = $request->cookie('locale');

        if (! is_string($locale) || ! in_array($locale, $supported, true)) {
            // The default goes first so it wins when the header is absent or matches nothing.
            $candidates = array_values(array_unique([config('app.locale'), ...$supported]));
            $locale = $request->getPreferredLanguage($candidates) ?? config('app.locale');
        }

        App::setLocale($locale);

        return $next($request);
    }
}
