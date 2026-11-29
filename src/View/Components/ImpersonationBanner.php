<?php

declare(strict_types=1);

namespace VmEngine\Authman\View\Components;

use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\Component;
use VmEngine\Authman\Support\Impersonation;

/**
 * <x-authman::impersonation-banner />: "You are signed in as …" with Stop, while impersonating.
 */
final class ImpersonationBanner extends Component
{
    public ?string $name = null;

    public function __construct(Impersonation $impersonation)
    {
        $user = $impersonation->isActive() ? Auth::user() : null;

        if ($user instanceof Model) {
            $this->name = (string) ($user->getAttribute('name') ?? $user->getAttribute('email'));
        }
    }

    public function shouldRender(): bool
    {
        return $this->name !== null;
    }

    public function render(): View
    {
        return view('authman::components.impersonation-banner');
    }
}
