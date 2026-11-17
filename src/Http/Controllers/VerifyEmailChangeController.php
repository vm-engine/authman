<?php

declare(strict_types=1);

namespace VmEngine\Authman\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use VmEngine\Authman\Contracts\AuthmanUser;
use VmEngine\Authman\Support\EmailChange;

/**
 * GET authman.email-change.verify (auth + signed): the signed-in owner confirms the address.
 */
final class VerifyEmailChangeController
{
    public function __invoke(Request $request, string $id, string $hash, EmailChange $emailChange): RedirectResponse
    {
        $user = $request->user();

        abort_unless($user instanceof Model && $user instanceof AuthmanUser && (string) $user->getKey() === $id, 403);
        abort_unless($emailChange->confirm($user, $hash), 403);

        return redirect()->route('profile.edit')->with('status', __('authman::authman.email_changed'));
    }
}
