<?php

declare(strict_types=1);

use VmEngine\Authman\Enums\ActivityEvent;
use VmEngine\Authman\Enums\LoginChannel;
use VmEngine\Authman\Enums\LoginFailureReason;
use VmEngine\Authman\Models\LoginAttempt;
use VmEngine\Authman\Support\Audit;
use VmEngine\Authman\Support\Impersonation;

it('shows your own sign-ins and actions, not other people\'s', function (): void {
    $ada = makeUser(['email' => 'ada@example.test', 'name' => 'Ada']);
    $joe = makeUser(['email' => 'joe@example.test', 'name' => 'Joe']);
    LoginAttempt::query()->create([
        'user_id' => $ada->id, 'login' => 'ada@example.test', 'ip_address' => '203.0.113.5', 'country_code' => 'ID',
        'user_agent' => 'Ada laptop', 'channel' => LoginChannel::Web, 'succeeded' => false, 'failure_reason' => LoginFailureReason::InvalidCredentials,
    ]);
    LoginAttempt::query()->create([
        'user_id' => $joe->id, 'login' => 'joe@example.test', 'ip_address' => '203.0.113.6',
        'user_agent' => 'Joe phone', 'channel' => LoginChannel::Web, 'succeeded' => true,
    ]);
    Audit::record(ActivityEvent::ProfileUpdated->value, $ada, actor: $ada);
    Audit::record(ActivityEvent::RoleCreated->value, null, actor: $joe);
    $this->actingAs($ada);

    $this->get(route('authman.account-activity'))->assertOk()
        ->assertSee('Ada laptop')->assertSee('Indonesia')->assertSee(__('authman::authman.reason_invalid_credentials'))
        ->assertSee('Profile updated')
        ->assertDontSee('Joe phone')->assertDontSee('Role created');
});

it('marks what an administrator did while signed in as you', function (): void {
    $admin = makeUser(['email' => 'admin@example.test']);
    $ada = makeUser(['email' => 'ada@example.test']);
    $this->actingAs($ada);
    session([Impersonation::SESSION_KEY => $admin->id]);
    Audit::record(ActivityEvent::ProfileUpdated->value, $ada);
    session()->forget(Impersonation::SESSION_KEY);

    $this->get(route('authman.account-activity'))->assertOk()->assertSee(__('authman::authman.account_by_admin'));
});

it('is in the settings navigation, and closed while impersonating', function (): void {
    $this->actingAs(makeUser());

    $this->get(route('profile.edit'))->assertSee(route('authman.account-activity'));

    $this->withSession([Impersonation::SESSION_KEY => makeUser(['email' => 'admin@example.test'])->id])
        ->get(route('authman.account-activity'))
        ->assertForbidden();
});
