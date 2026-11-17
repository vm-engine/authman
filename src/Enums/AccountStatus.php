<?php

declare(strict_types=1);

namespace VmEngine\Authman\Enums;

enum AccountStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';
}
