<?php

declare(strict_types=1);

use Livewire\Livewire;
use VmEngine\Authman\Enums\ActivityEvent;
use VmEngine\Authman\Models\Activity;
use VmEngine\Authman\Support\AdminNav;
use VmEngine\Authman\Support\Audit;
use VmEngine\Authman\Support\Impersonation;
use VmEngine\Authman\Tests\Fixtures\User;

function activityAdmin(): User
{
    $admin = grantAbilities(makeUser(['email' => 'admin@example.test', 'name' => 'Admin']), 'authman.access', 'authman.activity.read');
    test()->actingAs($admin);

    return $admin;
}

/**
 * @return list<string>
 */
function listedEvents(mixed $component): array
{
    return collect($component->instance()->activities->items())->pluck('event')->all();
}

it('needs authman.activity.read', function (): void {
    $this->actingAs(grantAbilities(makeUser(), 'authman.access'));

    Livewire::test('authman::admin.activity')->assertForbidden();
    expect(collect(AdminNav::visible())->pluck('label')->all())->not->toContain(__('authman::authman.nav_activity'));
});

it('is in the admin navigation for those who may read it', function (): void {
    activityAdmin();

    expect(collect(AdminNav::visible())->pluck('label')->all())->toBe([__('authman::authman.nav_activity')]);
});

it('lists who did what to which record, and filters', function (): void {
    $admin = activityAdmin();
    $joe = makeUser(['email' => 'joe@example.test', 'name' => 'Joe']);
    Audit::record(ActivityEvent::UserUpdated->value, $joe, ['before' => ['name' => 'J'], 'after' => ['name' => 'Joe']]);
    Audit::record('shop.refund', null, [], 'Refunded an order', actor: $joe);
    $this->actingAs($joe);
    session([Impersonation::SESSION_KEY => $admin->id]);
    Audit::record(ActivityEvent::ProfileUpdated->value, $joe);
    session()->forget(Impersonation::SESSION_KEY);
    $this->actingAs($admin);

    $this->get(route('authman.admin.activity.index'))->assertOk()
        ->assertSee('User updated')->assertSee('Refunded an order')->assertSee('Admin (as Joe)');

    $component = Livewire::test('authman::admin.activity');

    expect(listedEvents($component))->toBe(['profile_updated', 'shop.refund', 'user_updated'])
        ->and(listedEvents($component->set('group', 'custom')))->toBe(['shop.refund'])
        ->and(listedEvents($component->set('group', '')->set('impersonated', true)))->toBe(['profile_updated'])
        ->and(listedEvents($component->set('impersonated', false)->set('subjectType', $joe->getMorphClass())))->toBe(['profile_updated', 'user_updated'])
        ->and(listedEvents($component->set('subjectType', '')->set('user', (string) $joe->id)))->toBe(['profile_updated', 'shop.refund', 'user_updated'])
        ->and(listedEvents($component->set('user', (string) $admin->id)))->toBe(['profile_updated', 'user_updated'])
        ->and(listedEvents($component->set('user', '')->set('from', now()->addDay()->toDateString())))->toBe([]);
});

it('shows an entry\'s changes and details in a dialog', function (): void {
    activityAdmin();
    request()->headers->set('User-Agent', 'Pest browser');
    Audit::record(ActivityEvent::UserUpdated->value, makeUser(['email' => 'joe@example.test', 'name' => 'Joe']), ['before' => ['name' => 'Jo'], 'after' => ['name' => 'Joe']]);

    Livewire::test('authman::admin.activity')
        ->call('showDetails', Activity::query()->sole()->id)
        ->assertDispatched('modal-show', name: 'activity-details')
        ->assertSee('Pest browser')
        ->assertSee(__('authman::authman.activity_before'))
        ->assertSeeInOrder(['Name', 'Jo', 'Joe']);
});

it('finds users for the user filter', function (): void {
    activityAdmin();
    $joe = makeUser(['email' => 'joe@example.test', 'name' => 'Joe Bloggs']);
    $option = [['value' => (string) $joe->id, 'label' => 'Joe Bloggs (joe@example.test)']];

    $component = Livewire::test('authman::admin.activity');

    expect($component->instance()->searchUsers('blog'))->toBe($option)
        ->and($component->instance()->loadUsers((string) $joe->id))->toBe($option);
});
