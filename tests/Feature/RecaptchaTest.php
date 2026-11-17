<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use VmEngine\Authman\Enums\LoginFailureReason;
use VmEngine\Authman\Models\LoginAttempt;
use VmEngine\Authman\Support\Recaptcha;

beforeEach(function (): void {
    makeUser();
});

function enableRecaptcha(): void
{
    config(['authman.recaptcha.enabled' => true, 'authman.recaptcha.site_key' => 'site-key', 'authman.recaptcha.secret_key' => 'secret-key']);
}

it('does nothing while reCAPTCHA is off', function (): void {
    Http::fake();

    postLogin('ada@example.test')->assertRedirect('/dashboard');

    Http::assertNothingSent();
});

it('lets a verified token through', function (): void {
    enableRecaptcha();
    Http::fake([Recaptcha::VERIFY_URL => Http::response(['success' => true])]);

    postLogin('ada@example.test', 'password', ['g-recaptcha-response' => 'good-token'])->assertRedirect('/dashboard');

    Http::assertSent(fn (HttpRequest $request): bool => $request['secret'] === 'secret-key' && $request['response'] === 'good-token');
});

it('refuses a rejected or missing token and records it', function (): void {
    enableRecaptcha();
    Http::fake([Recaptcha::VERIFY_URL => Http::response(['success' => false])]);

    postLogin('ada@example.test', 'password', ['g-recaptcha-response' => 'bad-token'])->assertSessionHasErrors('recaptcha');
    postLogin('ada@example.test')->assertSessionHasErrors('recaptcha');

    expect(LoginAttempt::query()->where('failure_reason', LoginFailureReason::RecaptchaFailed)->count())->toBe(2);
    $this->assertGuest();
});

it('fails closed when Google cannot be reached', function (): void {
    enableRecaptcha();
    Http::fake([Recaptcha::VERIFY_URL => Http::failedConnection()]);

    postLogin('ada@example.test', 'password', ['g-recaptcha-response' => 'token'])->assertSessionHasErrors('recaptcha');
});

it('shows the widget on the login screen only when enabled', function (): void {
    $this->get(route('login'))->assertDontSee('g-recaptcha', false);

    enableRecaptcha();

    $this->get(route('login'))->assertSee('data-sitekey="site-key"', false);
});
