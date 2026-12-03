<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Schedule;
use VmEngine\Authman\Enums\LoginChannel;
use VmEngine\Authman\Models\Activity;
use VmEngine\Authman\Models\LoginAttempt;
use VmEngine\Authman\Support\Audit;

function agedRows(int $days): void
{
    Audit::record('shop.refund');
    Activity::query()->latest('id')->firstOrFail()->forceFill(['created_at' => now()->subDays($days)])->save();
    LoginAttempt::query()->create(['login' => 'ada', 'ip_address' => '10.0.0.1', 'channel' => LoginChannel::Web, 'succeeded' => true])
        ->forceFill(['created_at' => now()->subDays($days)])->save();
}

it('prunes activity and sign-in attempts past the retention period', function (): void {
    config(['authman.audit.retention_days' => 30]);
    agedRows(40);
    agedRows(10);

    $this->artisan('model:prune', ['--model' => [Activity::class, LoginAttempt::class]])->assertSuccessful();

    expect(Activity::query()->count())->toBe(1)
        ->and(LoginAttempt::query()->count())->toBe(1);
});

it('keeps everything without a retention period', function (): void {
    config(['authman.audit.retention_days' => null]);
    agedRows(4000);

    $this->artisan('model:prune', ['--model' => [Activity::class, LoginAttempt::class]])->assertSuccessful();

    expect(Activity::query()->count())->toBe(1)
        ->and(LoginAttempt::query()->count())->toBe(1);
});

it('schedules the daily prune only with a retention period', function (): void {
    $scheduled = function (): bool {
        app()->forgetInstance(Schedule::class);

        return collect(app(Schedule::class)->events())->contains(fn ($event): bool => str_contains((string) $event->command, 'model:prune'));
    };

    expect($scheduled())->toBeTrue();

    config(['authman.audit.retention_days' => null]);

    expect($scheduled())->toBeFalse();
});
