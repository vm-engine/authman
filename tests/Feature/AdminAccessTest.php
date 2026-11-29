<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;
use VmEngine\Authman\Support\AdminNav;

it('keeps guests and users without authman.access out of the admin', function (): void {
    $this->get(route('authman.admin.roles.index'))->assertRedirect(route('login'));

    $this->actingAs(grantAbilities(makeUser(), 'authman.roles.read'))->get(route('authman.admin.roles.index'))->assertForbidden();
});

it('shows only the screens the user may open', function (): void {
    $this->actingAs(grantAbilities(makeUser(), 'authman.access', 'authman.roles.read', 'authman.users.read'));

    expect(collect(AdminNav::visible())->pluck('label')->all())->toBe([__('authman::authman.nav_users'), __('authman::authman.nav_roles')]);
});

it('shows nothing without authman.access', function (): void {
    $this->actingAs(grantAbilities(makeUser(), 'authman.roles.read'));

    expect(AdminNav::visible())->toBe([])
        ->and(Blade::render('<x-authman::admin-nav />'))->not->toContain(__('authman::authman.nav_heading'));
});

it('renders the sidebar group for allowed screens', function (): void {
    $this->actingAs(grantAbilities(makeUser(), 'authman.access', 'authman.security.read'));

    $html = Blade::render('<x-authman::admin-nav />');

    expect($html)->toContain(__('authman::authman.nav_heading'))
        ->toContain(route('authman.admin.security.attempts'))
        ->toContain(route('authman.admin.security.blocked'))
        ->not->toContain(route('authman.admin.roles.index'));
});
