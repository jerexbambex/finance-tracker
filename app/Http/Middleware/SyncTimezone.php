<?php

namespace App\Http\Middleware;

use Closure;
use DateTimeZone;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Saves the timezone the browser reports (the "tz" cookie) on the signed-in
 * user, so due dates are judged against the user's own calendar day.
 */
class SyncTimezone
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $timezone = $request->cookie('tz');

        if ($user && is_string($timezone) && $timezone !== $user->timezone
            && in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
            $user->forceFill(['timezone' => $timezone])->saveQuietly();
        }

        return $next($request);
    }
}
