<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use VmEngine\Authman\Events\EmailChanged;
use VmEngine\Authman\Events\ProfileUpdated;
use VmEngine\Authman\Notifications\EmailChangeVerification;

beforeEach(function (): void {
    Notification::fake();
    Storage::fake('public');
});

function emailChangeUrl(int $userId, string $email, int $minutes = 60): string
{
    return URL::temporarySignedRoute('authman.email-change.verify', now()->addMinutes($minutes), ['id' => $userId, 'hash' => sha1($email)]);
}

it('serves the profile screen under the starter-kit route name, with the extra links', function (): void {
    $this->actingAs(makeUser())
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertSee('Ada Lovelace')
        ->assertSee(route('appearance.edit'));
});

it('saves the name and username', function (): void {
    Event::fake([ProfileUpdated::class]);
    $user = makeUser();
    $this->actingAs($user);

    Livewire::test('authman::profile')
        ->set('name', 'Ada King')
        ->set('username', 'ada')
        ->call('save')
        ->assertHasNoErrors();

    expect($user->fresh()->name)->toBe('Ada King')
        ->and($user->fresh()->username)->toBe('ada');
    Event::assertDispatched(ProfileUpdated::class);
});

it('refuses a username someone else has', function (): void {
    makeUser(['email' => 'grace@example.test', 'username' => 'grace']);
    $this->actingAs(makeUser());

    Livewire::test('authman::profile')->set('username', 'grace')->call('save')->assertHasErrors('username');
});

it('emails a link to a new address and keeps the old one until it is opened', function (): void {
    $user = makeUser();
    $this->actingAs($user);

    Livewire::test('authman::profile')
        ->set('email', 'new@example.test')
        ->call('save')
        ->assertSet('pendingEmail', 'new@example.test');

    expect($user->fresh()->email)->toBe('ada@example.test')
        ->and($user->fresh()->pending_email)->toBe('new@example.test');
    Notification::assertSentOnDemand(
        EmailChangeVerification::class,
        fn (EmailChangeVerification $notification, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'new@example.test',
    );
});

it('switches the address when the signed link is opened', function (): void {
    Event::fake([EmailChanged::class]);
    $user = makeUser(['pending_email' => 'new@example.test', 'email_verified_at' => null]);

    $this->actingAs($user)->get(emailChangeUrl($user->id, 'new@example.test'))->assertRedirect(route('profile.edit'));

    $user->refresh();
    expect($user->email)->toBe('new@example.test')
        ->and($user->pending_email)->toBeNull()
        ->and($user->email_verified_at)->not->toBeNull();
    Event::assertDispatched(EmailChanged::class, fn (EmailChanged $event): bool => $event->oldEmail === 'ada@example.test');
});

it('rejects tampered, foreign and expired links', function (): void {
    $user = makeUser(['pending_email' => 'new@example.test']);
    $other = makeUser(['email' => 'other@example.test']);

    $this->actingAs($user)->get(emailChangeUrl($user->id, 'evil@example.test'))->assertForbidden();
    $this->actingAs($other)->get(emailChangeUrl($user->id, 'new@example.test'))->assertForbidden();

    $url = emailChangeUrl($user->id, 'new@example.test');
    $this->travel(61)->minutes();
    $this->actingAs($user)->get($url)->assertForbidden();

    expect($user->fresh()->email)->toBe('ada@example.test');
});

it('rejects the link when the address was taken in the meantime', function (): void {
    $user = makeUser(['pending_email' => 'new@example.test']);
    makeUser(['email' => 'new@example.test']);

    $this->actingAs($user)->get(emailChangeUrl($user->id, 'new@example.test'))->assertForbidden();
});

it('uploads, replaces and removes the avatar', function (): void {
    $user = makeUser();
    $this->actingAs($user);

    $component = Livewire::test('authman::profile')
        ->set('avatar', UploadedFile::fake()->image('me.png', 200, 200))
        ->call('saveAvatar')
        ->assertHasNoErrors();
    $first = $user->fresh()->avatar_path;
    Storage::disk('public')->assertExists($first);

    $component->set('avatar', UploadedFile::fake()->image('me2.png', 200, 200))->call('saveAvatar');
    Storage::disk('public')->assertMissing($first);

    $component->call('removeAvatar');
    expect($user->fresh()->avatar_path)->toBeNull();
});

it('rejects an oversized avatar', function (): void {
    $this->actingAs(makeUser());

    Livewire::test('authman::profile')
        ->set('avatar', UploadedFile::fake()->image('big.png', 2000, 2000))
        ->call('saveAvatar')
        ->assertHasErrors('avatar');
});
