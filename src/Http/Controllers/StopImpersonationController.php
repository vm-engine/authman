<?php

declare(strict_types=1);

namespace VmEngine\Authman\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use VmEngine\Authman\Support\Impersonation;

final class StopImpersonationController
{
    public function __invoke(Impersonation $impersonation): RedirectResponse
    {
        if (! $impersonation->isActive()) {
            return redirect()->back();
        }

        return $impersonation->stop() === null
            ? redirect()->route('login')
            : redirect()->route('authman.admin.users.index');
    }
}
