<?php

declare(strict_types=1);

namespace VmEngine\Authman\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use VmEngine\Authman\Contracts\AuthmanUser;
use VmEngine\Authman\Support\SecondFactor;

/**
 * Route middleware for sensitive pages: identity must have been verified recently.
 */
final class RequireOtp
{
    public function __construct(private readonly SecondFactor $secondFactor) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, ?string $minutes = null): Response
    {
        $user = $request->user();

        if (! $user instanceof AuthmanUser
            || $this->secondFactor->isFresh($minutes === null ? null : (int) $minutes)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => __('authman::authman.verify_identity_required')], 403);
        }

        $request->session()->put('url.intended', $request->fullUrl());

        return redirect()->route('authman.verify-identity');
    }
}
