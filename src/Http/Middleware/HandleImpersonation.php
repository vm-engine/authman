<?php

declare(strict_types=1);

namespace VmEngine\Authman\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use VmEngine\Authman\Support\Impersonation;
use VmEngine\Authman\Support\Translate;

/**
 * While an admin is signed in as someone else: credential and admin pages refuse (403, not a
 * redirect, so nothing loops), and logging out ends the whole session.
 */
final class HandleImpersonation
{
    public function __construct(private readonly Impersonation $impersonation) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession() || ! $this->impersonation->isActive()) {
            return $next($request);
        }

        if ($request->routeIs('logout')) {
            $this->impersonation->endSession();

            return redirect('/');
        }

        $blocked = array_values(array_map('strval', (array) config('authman.impersonation.blocked_routes', [])));

        if ($blocked !== [] && $request->routeIs(...$blocked)) {
            abort(403, Translate::line('authman::authman.impersonation_blocked'));
        }

        return $next($request);
    }
}
