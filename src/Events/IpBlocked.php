<?php

declare(strict_types=1);

namespace VmEngine\Authman\Events;

use Carbon\CarbonInterface;
use Illuminate\Foundation\Events\Dispatchable;

final class IpBlocked
{
    use Dispatchable;

    public function __construct(public readonly string $ip, public readonly CarbonInterface $until) {}
}
