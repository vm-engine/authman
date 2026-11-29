<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use VmEngine\Authman\Models\Invitation;
use VmEngine\Authman\Notifications\InvitationMail;
use VmEngine\Authman\Support\Invitations;
use VmEngine\Authman\Tests\Fixtures\User;

beforeEach(fn () => Notification::fake());

/**
 * Invite $user and return the token from the emailed link.
 */
function inviteToken(User $user): string
{
    app(Invitations::class)->send($user);
    $url = '';
    Notification::assertSentTo($user, InvitationMail::class, function (InvitationMail $mail) use (&$url): bool {
        $url = $mail->url;

        return true;
    });

    return basename((string) parse_url($url, PHP_URL_PATH));
}

it('emails a single-use link and stores only its hash', function (): void {
    $user = makeUser(['email_verified_at' => null]);
    $token = inviteToken($user);

    expect(strlen($token))->toBe(64)
        ->and(Invitation::query()->value('token_hash'))->toBe(hash('sha256', $token))
        ->and(app(Invitations::class)->find($token)?->user_id)->toBe($user->id);
});

it('voids the old link when a new one is sent', function (): void {
    $user = makeUser();
    $old = inviteToken($user);
    $new = inviteToken($user);

    expect(app(Invitations::class)->find($old))->toBeNull()
        ->and(app(Invitations::class)->find($new))->not->toBeNull();
});

it('sets the password, verifies the email and signs the user in', function (): void {
    $user = makeUser(['email_verified_at' => null]);
    $token = inviteToken($user);

    $this->get(route('authman.invitation', $token))->assertOk()->assertSee($user->email);

    Livewire::test('authman::invitation', ['token' => $token])
        ->set('password', 'Brand-new-pass-1')->set('password_confirmation', 'Brand-new-pass-1')
        ->call('accept')
        ->assertRedirect('/dashboard');

    $user->refresh();
    expect(Hash::check('Brand-new-pass-1', $user->password))->toBeTrue()
        ->and($user->email_verified_at)->not->toBeNull()
        ->and(Invitation::query()->value('accepted_at'))->not->toBeNull()
        ->and(app(Invitations::class)->find($token))->toBeNull();
    $this->assertAuthenticatedAs($user);
});

it('turns away used and expired links with a message', function (): void {
    $user = makeUser();
    $token = inviteToken($user);
    Invitation::query()->update(['accepted_at' => now()]);

    $this->get(route('authman.invitation', $token))->assertOk()->assertSee(__('authman::authman.invitation_invalid'));

    $fresh = inviteToken($user);
    $this->travel(49)->hours();

    Livewire::test('authman::invitation', ['token' => $fresh])->assertSet('valid', false);
});

it('rate-limits the invitation page', function (): void {
    foreach (range(1, 10) as $attempt) {
        $this->get(route('authman.invitation', 'nope'))->assertOk();
    }

    $this->get(route('authman.invitation', 'nope'))->assertTooManyRequests();
});

it('lets a link be used once even when two submissions race', function (): void {
    $user = makeUser();
    $invitation = app(Invitations::class)->find(inviteToken($user));

    expect(app(Invitations::class)->accept($invitation, 'First-pass-123!'))->not->toBeNull()
        ->and(app(Invitations::class)->accept($invitation, 'Second-pass-123!'))->toBeNull()
        ->and(Hash::check('First-pass-123!', $user->fresh()->password))->toBeTrue();
});
