<?php

declare(strict_types=1);

namespace VmEngine\Authman\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use VmEngine\Authman\Contracts\AuthmanUser;
use VmEngine\Authman\Support\Impersonation;

/**
 * Web group (and Livewire persistent middleware): a forced or expired password has to be
 * changed before anything else is reachable.
 */
final class RequirePasswordChange
{
    /** Routes that stay reachable while a change is pending. */
    private const EXEMPT = ['authman.password.change', 'logout', 'verification.*', 'livewire.*', '*livewire.update'];

    public function __construct(private readonly Impersonation $impersonation) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof AuthmanUser
            || $request->routeIs(...self::EXEMPT)
            // An admin signed in as someone else can't reach the page this would send them to
            // (it's blocked), so don't trap them.
            || $this->impersonation->isActive()
            || (! $user->mustChangePassword() && ! $user->passwordHasExpired())) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => __('authman::authman.password_change_required')], 403);
        }

        if ($request->isMethod('GET') && $request->hasSession()) {
            $request->session()->put('url.intended', $request->fullUrl());
        }

        return redirect()->route('authman.password.change');
    }
}
