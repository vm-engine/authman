<?php

declare(strict_types=1);

namespace VmEngine\Authman\View\Components;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;
use VmEngine\Authman\Support\AdminNav as AdminNavItems;

/**
 * <x-authman::admin-nav />: a flux:sidebar.group of the admin screens the user may open.
 */
final class AdminNav extends Component
{
    /** @var list<array{label?: string, url?: string, icon?: string, current?: bool, component?: string}> */
    public array $items;

    public function __construct()
    {
        $this->items = AdminNavItems::visible();
    }

    public function shouldRender(): bool
    {
        return $this->items !== [];
    }

    public function render(): View
    {
        return view('authman::components.admin-nav');
    }
}
