<?php

declare(strict_types=1);

use HosseinHezami\PermissionManager\Models\Role;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Livewire\Component;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use VmEngine\Authman\Enums\LoginFailureReason;
use VmEngine\Authman\Livewire\Concerns\WithOtpProtection;
use VmEngine\Authman\Models\LoginAttempt;
use VmEngine\Authman\Support\CredentialResolver;
use VmEngine\Authman\Support\SecondFactor;

beforeEach(fn () => Notification::fake());

it('picks the authenticator app when there is one and email otherwise', function (): void {
    $user = makeUser();
    expect(app(SecondFactor::class)->method($user))->toBe('email');

    $user->forceFill(['two_factor_secret' => encrypt((new Google2FA)->generateSecretKey()), 'two_factor_confirmed_at' => now()])->save();
    expect(app(SecondFactor::class)->method($user->fresh()))->toBe('app');
});

it('keeps OTP-protected routes closed until identity is verified, then open for the window', function (): void {
    Route::middleware(['web', 'auth', 'authman.otp'])->get('vault', fn (): string => 'vault');
    $this->actingAs(makeUser());

    $this->get('/vault')->assertRedirect(route('authman.verify-identity'));
    expect(session('url.intended'))->toEndWith('/vault');

    $this->withSession(['authman.otp_verified_at' => now()->getTimestamp()])->get('/vault')->assertOk();

    $this->travel(16)->minutes();
    $this->get('/vault')->assertRedirect(route('authman.verify-identity'));
});

it('verifies identity with an emailed code and returns to the intended page', function (): void {
    $user = makeUser();
    $this->actingAs($user)->withSession(['url.intended' => url('/dashboard')]);

    $component = Livewire::test('authman::verify-identity')->assertSet('method', 'email');

    $component->set('code', sentOtpCode($user))->call('verify')->assertRedirect('/dashboard');

    expect(session('authman.otp_verified_at'))->toBeInt()
        ->and(session('authman.session_verified'))->toBeTrue()
        ->and($user->fresh()->last_2fa_at)->not->toBeNull();
});

it('verifies identity with an authenticator-app code', function (): void {
    $secret = (new Google2FA)->generateSecretKey();
    $user = makeUser();
    $user->forceFill(['two_factor_secret' => encrypt($secret), 'two_factor_confirmed_at' => now()])->save();
    $this->actingAs($user->fresh());

    Livewire::test('authman::verify-identity')
        ->assertSet('method', 'app')
        ->set('code', (new Google2FA)->getCurrentOtp($secret))
        ->call('verify')
        ->assertRedirect('/dashboard');

    Notification::assertNothingSent();
});

it('rejects a wrong identity code and records it', function (): void {
    $this->actingAs(makeUser());

    Livewire::test('authman::verify-identity')->set('code', '000000')->call('verify')->assertHasErrors('code');

    expect(LoginAttempt::query()->latest('id')->first()->failure_reason)->toBe(LoginFailureReason::EmailOtpFailed);
});

it('limits identity-code guesses per account, like Fortify\'s 2FA challenge', function (): void {
    $secret = (new Google2FA)->generateSecretKey();
    $user = makeUser();
    $user->forceFill(['two_factor_secret' => encrypt($secret), 'two_factor_confirmed_at' => now()])->save();
    $this->actingAs($user->fresh());
    $component = Livewire::test('authman::verify-identity');

    foreach (range(1, 5) as $attempt) {
        $component->set('code', '000000')->call('verify')->assertHasErrors('code');
    }

    $component->set('code', (new Google2FA)->getCurrentOtp($secret))->call('verify')
        ->assertHasErrors(['code' => CredentialResolver::lockoutMessage(60)])
        ->assertNoRedirect();

    $this->travel(61)->seconds();

    $component->set('code', (new Google2FA)->getCurrentOtp($secret))->call('verify')->assertRedirect('/dashboard');
});

it('lets Livewire actions demand a fresh identity check', function (): void {
    $component = new class extends Component
    {
        use WithOtpProtection;

        public bool $ran = false;

        public function act(): void
        {
            if (! $this->ensureOtpVerified()) {
                return;
            }

            $this->ran = true;
        }

        public function render(): string
        {
            return '<div></div>';
        }
    };
    $this->actingAs(makeUser());

    Livewire::test($component)->call('act')->assertSet('ran', false)->assertRedirect(route('authman.verify-identity'));

    session(['authman.otp_verified_at' => now()->getTimestamp()]);
    Livewire::test($component)->call('act')->assertSet('ran', true);
});

describe('two-factor refresh', function (): void {
    beforeEach(fn () => config(['authman.two_factor.refresh_hours' => 24]));

    it('trusts sessions that started with a full login', function (): void {
        makeUser();
        postLogin('ada@example.test');

        $this->get('/dashboard')->assertOk();
    });

    it('re-checks a remember-me session after the window', function (): void {
        $this->actingAs(makeUser(['last_2fa_at' => now()->subHours(30)]))
            ->get('/dashboard')
            ->assertRedirect(route('authman.verify-identity'));
    });

    it('lets a remember-me session through inside the window and remembers it', function (): void {
        $this->actingAs(makeUser(['last_2fa_at' => now()->subHours(2)]))->get('/dashboard')->assertOk();

        expect(session('authman.session_verified'))->toBeTrue();
    });

    it('uses the super-admin interval for super admins', function (): void {
        config(['authman.two_factor.super_admin_refresh_hours' => 1]);
        Role::query()->create(['name' => 'Super Admin', 'slug' => 'super-admin']);
        $user = makeUser(['last_2fa_at' => now()->subHours(2)]);
        $user->assignRole('super-admin');

        $this->actingAs($user->fresh())->get('/dashboard')->assertRedirect(route('authman.verify-identity'));
    });

    it('is off without refresh_hours', function (): void {
        config(['authman.two_factor.refresh_hours' => null]);

        $this->actingAs(makeUser(['last_2fa_at' => now()->subDays(30)]))->get('/dashboard')->assertOk();
    });
});
