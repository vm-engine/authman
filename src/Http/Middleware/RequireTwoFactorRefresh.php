<?php

declare(strict_types=1);

namespace VmEngine\Authman\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use VmEngine\Authman\Contracts\AuthmanUser;
use VmEngine\Authman\Support\Impersonation;

/**
 * Web group: a session restored from a remember-me cookie must pass a second factor again
 * once two_factor.refresh_hours have gone by since the last one. Sessions that began with a
 * full login are marked verified by RecordSuccessfulLogin and pass straight through.
 */
final class RequireTwoFactorRefresh
{
    private const EXEMPT = ['authman.verify-identity', 'authman.password.change', 'logout', 'livewire.*', '*livewire.update'];

    public function __construct(private readonly Impersonation $impersonation) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof AuthmanUser
            || ! $request->hasSession()
            // An admin signed in as someone else can't reach the page this would send them to
            // (it's blocked), so don't trap them.
            || $this->impersonation->isActive()
            || $request->session()->get('authman.session_verified') === true
            || $request->routeIs(...self::EXEMPT)) {
            return $next($request);
        }

        $hours = $this->hours($user);
        $last = $user->lastTwoFactorAt();

        if ($hours === null || ($last !== null && $last->copy()->addHours($hours)->isFuture())) {
            $request->session()->put('authman.session_verified', true);

            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => __('authman::authman.verify_identity_required')], 403);
        }

        if ($request->isMethod('GET')) {
            $request->session()->put('url.intended', $request->fullUrl());
        }

        return redirect()->route('authman.verify-identity');
    }

    private function hours(AuthmanUser $user): ?int
    {
        $hours = config('authman.two_factor.refresh_hours');

        if ($user->isSuperAdmin() && config('authman.two_factor.super_admin_refresh_hours') !== null) {
            $hours = config('authman.two_factor.super_admin_refresh_hours');
        }

        return is_numeric($hours) && (int) $hours > 0 ? (int) $hours : null;
    }
}
