<?php

declare(strict_types=1);

namespace VmEngine\Authman\Events;

use Illuminate\Foundation\Events\Dispatchable;
use VmEngine\Authman\Contracts\AuthmanUser;

final class ProfileUpdated
{
    use Dispatchable;

    /**
     * @param  array<string, array<string, mixed>>  $changes  Audit::diff() of the saved fields; [] when nothing changed
     */
    public function __construct(public readonly AuthmanUser $user, public readonly array $changes = []) {}
}
