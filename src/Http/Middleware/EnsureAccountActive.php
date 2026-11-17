<?php

declare(strict_types=1);

namespace VmEngine\Authman\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpFoundation\Response;
use VmEngine\Authman\Contracts\AuthmanUser;

/**
 * Web group: an account deactivated while signed in is signed out on its next request.
 */
final class EnsureAccountActive
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof AuthmanUser || $user->isActive()) {
            return $next($request);
        }

        Auth::guard((string) config('fortify.guard', 'web'))->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        $message = __('authman::authman.inactive');

        return $request->expectsJson()
            ? response()->json(['message' => $message], 403)
            : redirect()->route('login')->withErrors([Fortify::username() => $message]);
    }
}
