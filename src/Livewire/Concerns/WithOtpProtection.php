<?php

declare(strict_types=1);

namespace VmEngine\Authman\Livewire\Concerns;

use VmEngine\Authman\Support\SecondFactor;

/**
 * For Livewire actions that need a recent identity check (e.g. permanent delete):
 *
 *     if (! $this->ensureOtpVerified()) { return; }
 */
trait WithOtpProtection
{
    protected function ensureOtpVerified(?int $minutes = null): bool
    {
        if (app(SecondFactor::class)->isFresh($minutes)) {
            return true;
        }

        // In a Livewire update the previous URL is the page the action came from.
        session()->put('url.intended', url()->previous());
        $this->redirectRoute('authman.verify-identity');

        return false;
    }
}
