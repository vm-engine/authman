<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use VmEngine\Authman\Contracts\CountryDatabase;
use VmEngine\Authman\Enums\ActivityEvent;
use VmEngine\Authman\Models\Activity;
use VmEngine\Authman\Models\Role;
use VmEngine\Authman\Support\Audit;
use VmEngine\Authman\Support\Impersonation;
use VmEngine\Authman\Tests\Fixtures\FakeCountryDatabase;

it('records who did what, to what, from where', function (): void {
    $this->app->instance(CountryDatabase::class, new FakeCountryDatabase(['8.8.8.8' => 'US']));
    request()->server->set('REMOTE_ADDR', '8.8.8.8');
    request()->headers->set('User-Agent', 'Pest browser');
    $ada = makeUser(['name' => 'Ada']);
    $role = Role::query()->create(['name' => 'Clerk', 'slug' => 'clerk']);
    $this->actingAs($ada);

    Audit::record('shop.refund', $role, ['amount' => 25], 'Refunded an order');

    $entry = Activity::query()->sole();
    expect($entry->only(['user_id', 'impersonator_id', 'event', 'subject_type', 'subject_id', 'ip_address', 'country_code', 'user_agent']))->toEqual([
        'user_id' => $ada->id, 'impersonator_id' => null, 'event' => 'shop.refund',
        'subject_type' => $role->getMorphClass(), 'subject_id' => (string) $role->id,
        'ip_address' => '8.8.8.8', 'country_code' => 'US', 'user_agent' => 'Pest browser',
    ])
        ->and($entry->properties)->toBe(['amount' => 25, 'label' => 'Clerk', 'description' => 'Refunded an order'])
        ->and($entry->sentence())->toBe('Refunded an order')
        ->and($entry->actorLabel())->toBe('Ada')
        ->and($entry->subjectLabel())->toBe('Clerk')
        ->and($entry->countryName())->toBe('United States')
        ->and($entry->extras())->toBe([['label' => 'Amount', 'value' => '25']]);
});

it('names the admin behind an impersonated session, and System when nobody is signed in', function (): void {
    $admin = makeUser(['email' => 'admin@example.test', 'name' => 'Admin']);
    $joe = makeUser(['email' => 'joe@example.test', 'name' => 'Joe']);

    Audit::record('nightly.cleanup');
    $this->actingAs($joe);
    session([Impersonation::SESSION_KEY => $admin->id]);
    Audit::record('shop.refund', $joe);

    [$system, $impersonated] = Activity::query()->orderBy('id')->get()->all();
    expect($system->actorLabel())->toBe('System')
        ->and($system->sentence())->toBe('nightly.cleanup')
        ->and($impersonated->only(['user_id', 'impersonator_id']))->toEqual(['user_id' => $joe->id, 'impersonator_id' => $admin->id])
        ->and($impersonated->actorLabel())->toBe('Admin (as Joe)')
        ->and($impersonated->subjectUserKey())->toBe((string) $joe->id);
});

it('takes an explicit actor, without impersonation context', function (): void {
    $admin = makeUser(['email' => 'admin@example.test', 'name' => 'Admin']);
    $joe = makeUser(['email' => 'joe@example.test', 'name' => 'Joe']);
    $this->actingAs($joe);
    session([Impersonation::SESSION_KEY => $admin->id]);

    Audit::record(ActivityEvent::ImpersonationStarted->value, $joe, actor: $admin);

    $entry = Activity::query()->sole();
    expect($entry->only(['user_id', 'impersonator_id']))->toEqual(['user_id' => $admin->id, 'impersonator_id' => null])
        ->and($entry->sentence())->toBe('Started signing in as another user');
});

it('writes nothing when the surrounding transaction rolls back', function (): void {
    rescue(fn () => DB::transaction(function (): void {
        Audit::record('shop.refund');

        throw new RuntimeException('rolled back');
    }), report: false);

    DB::transaction(fn () => Audit::record('shop.paid'));

    expect(Activity::query()->pluck('event')->all())->toBe(['shop.paid']);
});

it('keeps the properties encrypted at rest and cuts long values', function (): void {
    config(['authman.audit.max_value_length' => 5]);

    Audit::record('shop.note', null, ['before' => ['note' => 'secret-before'], 'after' => ['note' => 'short']]);

    expect(DB::table('activities')->value('properties'))->not->toContain('secret')
        ->and(Activity::query()->sole()->changes())->toBe([['label' => 'Note', 'before' => 'secre…', 'after' => 'short']]);
});

it('compares before and after, keeping only what changed', function (): void {
    expect(Audit::diff(['name' => 'Ada', 'status' => 'active'], ['name' => 'Ada L.', 'status' => 'active']))
        ->toBe(['before' => ['name' => 'Ada'], 'after' => ['name' => 'Ada L.']])
        ->and(Audit::diff(['name' => 'Ada'], ['name' => 'Ada']))->toBe([])
        ->and(Audit::diff([], ['nickname' => 'Countess']))->toBe(['before' => ['nickname' => null], 'after' => ['nickname' => 'Countess']]);
});

it('finds entries by the user involved and by group', function (): void {
    $ada = makeUser(['email' => 'ada@example.test']);
    $joe = makeUser(['email' => 'joe@example.test']);
    Audit::record(ActivityEvent::UserUpdated->value, $joe, actor: $ada);
    Audit::record(ActivityEvent::PasswordChanged->value, $ada, actor: $ada);
    Audit::record('shop.refund', actor: $joe);

    expect(Activity::query()->involving($joe->id)->count())->toBe(2)
        ->and(Activity::query()->involving($ada->id)->count())->toBe(2)
        ->and(Activity::query()->inGroup('users')->pluck('event')->all())->toBe(['user_updated'])
        ->and(Activity::query()->inGroup('custom')->pluck('event')->all())->toBe(['shop.refund']);
});
