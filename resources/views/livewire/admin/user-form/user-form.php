<?php

use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use VmEngine\Authman\Contracts\AuthmanUser;
use VmEngine\Authman\Enums\AccountStatus;
use VmEngine\Authman\Events\UserCreated;
use VmEngine\Authman\Events\UserRolesChanged;
use VmEngine\Authman\Events\UserUpdated;
use VmEngine\Authman\Livewire\Concerns\WithErrorSummary;
use VmEngine\Authman\Livewire\Concerns\WithUserFields;
use VmEngine\Authman\Models\Activity;
use VmEngine\Authman\Models\LoginAttempt;
use VmEngine\Authman\Models\Role;
use VmEngine\Authman\Support\Audit;
use VmEngine\Authman\Support\Invitations;
use VmEngine\Authman\Support\Lockout;
use VmEngine\Authman\Support\UserFields;
use VmEngine\Authman\Support\UserGuard;
use VmEngine\Authman\Support\Users;

/**
 * <livewire:authman::admin.user-form />: create a user (invitation or temporary password) or
 * edit one, with roles, the host's extra fields and account actions.
 */
new class extends Component
{
    use WithErrorSummary;
    use WithUserFields;

    /** The edited user's key; null when creating. */
    #[Locked]
    public ?string $userId = null;

    #[Locked]
    public bool $canAssignRoles = false;

    public string $name = '';

    public string $username = '';

    public string $email = '';

    public bool $emailVerified = false;

    public string $status = 'active';

    public bool $emailOtp = false;

    /** Days, or '' for the default. */
    public string $passwordExpiryDays = '';

    /** @var list<string> role slugs */
    public array $roles = [];

    /** 'invite' or 'password'; create only. */
    public string $passwordMode = 'invite';

    public string $password = '';

    public string $password_confirmation = '';

    public bool $mustChangePassword = true;

    public function mount(?string $user = null): void
    {
        $this->canAssignRoles = Gate::allows('authman.roles.update');

        if ($user === null) {
            $this->authorize('authman.users.create');
            $this->fillUserFields('admin', null);

            return;
        }

        $this->authorize('authman.users.update');
        $target = $this->target($user);
        $this->userId = (string) $target->getKey();
        $this->name = (string) $target->getAttribute('name');
        $this->username = (string) $target->getAttribute('username');
        $this->email = (string) $target->getAttribute('email');
        $this->emailVerified = $target->getAttribute('email_verified_at') !== null;
        $this->status = $target->isActive() ? AccountStatus::Active->value : AccountStatus::Inactive->value;
        $this->emailOtp = (bool) $target->getAttribute('email_otp_enabled');
        $this->passwordExpiryDays = (string) $target->getAttribute('password_expiry_days');
        $this->roles = Users::roleSlugs($target);
        $this->mustChangePassword = false;
        $this->fillUserFields('admin', $target);
    }

    #[Computed]
    public function editedUser(): (Model&AuthmanUser)|null
    {
        return $this->userId === null ? null : Users::find($this->userId);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    #[Computed]
    public function roleOptions(): array
    {
        $superAdmin = app(UserGuard::class)->superAdminSlug();
        $actorIsSuperAdmin = Users::actor()->isSuperAdmin();

        return Role::query()->orderBy('name')->get()
            ->reject(fn (Role $role): bool => $role->slug === $superAdmin && ! $actorIsSuperAdmin)
            ->map(fn (Role $role): array => ['value' => (string) $role->slug, 'label' => (string) $role->name])
            ->values()
            ->all();
    }

    #[Computed]
    public function hasExtraFields(): bool
    {
        return app(UserFields::class)->fields('admin') !== [] || app(UserFields::class)->sections('admin') !== [];
    }

    #[Computed]
    public function hasAccountActions(): bool
    {
        $user = $this->editedUser;

        return $user !== null && ($user->lockedUntil() !== null || $user->usesAuthenticatorApp() || $user->hasPendingInvitation());
    }

    /**
     * @return Collection<int, LoginAttempt>
     */
    #[Computed]
    public function recentLogins(): Collection
    {
        return $this->userId === null
            ? new Collection
            : LoginAttempt::query()->where('user_id', $this->userId)->latest('id')->limit(10)->get();
    }

    /**
     * @return Collection<int, Activity>
     */
    #[Computed]
    public function recentActivity(): Collection
    {
        return $this->userId === null || ! Gate::allows('authman.activity.read')
            ? new Collection
            : Activity::query()->involving($this->userId)->with(['user', 'impersonator'])->latest('id')->limit(10)->get();
    }

    public function save(): void
    {
        $actor = Users::actor();
        $target = $this->userId === null ? null : $this->target($this->userId);
        $this->authorize($target === null ? 'authman.users.create' : 'authman.users.update');

        $model = Users::model();
        $userFields = app(UserFields::class);
        $settingPassword = $target === null && $this->passwordMode === 'password';

        $valid = $this->validateOrFocus([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique($model, 'email')->ignore($target?->getKey())],
            'username' => config('authman.username.enabled')
                ? ['nullable', 'string', 'min:3', 'max:50', 'alpha_dash', Rule::unique($model, 'username')->ignore($target?->getKey())]
                : [],
            'status' => ['required', Rule::enum(AccountStatus::class)],
            'emailVerified' => ['boolean'],
            'emailOtp' => ['boolean'],
            'passwordExpiryDays' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'roles' => ['array'],
            'roles.*' => ['string', Rule::exists('roles', 'slug')],
            'passwordMode' => $target === null ? ['required', Rule::in(['invite', 'password'])] : [],
            'password' => $settingPassword ? ['required', 'string', Password::default(), 'confirmed'] : ['nullable', 'string', Password::default(), 'confirmed'],
            'mustChangePassword' => ['boolean'],
            ...$userFields->rules('admin', $target),
        ], [], $userFields->attributes('admin'));

        if (! $valid) {
            return;
        }

        $current = $target === null ? [] : Users::roleSlugs($target);
        $tracked = ['name', 'email', 'username', 'status', 'email_verified_at', 'email_otp_enabled', 'password_expiry_days', 'must_change_password', ...array_keys($userFields->fields('admin'))];
        $before = $target?->only($tracked) ?? [];
        $refusal = app(UserGuard::class)->cannotChangeRoles($actor, $target, $current, array_values(array_unique($this->roles)));

        if ($refusal !== null) {
            $this->addError('roles', __($refusal));

            return;
        }

        if ($target !== null && $target->isActive() && $this->status === AccountStatus::Inactive->value) {
            $refusal = app(UserGuard::class)->cannotRemove($actor, $target);

            if ($refusal !== null) {
                $this->addError('status', __($refusal));

                return;
            }
        }

        // An invited user gets a random password nobody knows until they accept.
        $newPassword = match (true) {
            $target !== null => $this->password,
            $settingPassword => $this->password,
            default => Str::random(64),
        };

        $user = DB::transaction(function () use ($target, $model, $userFields, $newPassword, $current): Model&AuthmanUser {
            $user = $target ?? new $model;
            $user->forceFill([
                'name' => $this->name,
                'email' => $this->email,
                'status' => AccountStatus::from($this->status),
                'email_otp_enabled' => $this->emailOtp,
                'password_expiry_days' => $this->passwordExpiryDays === '' ? null : (int) $this->passwordExpiryDays,
                'email_verified_at' => $this->emailVerified ? ($user->getAttribute('email_verified_at') ?? now()) : null,
            ]);

            if (config('authman.username.enabled')) {
                $user->forceFill(['username' => $this->username !== '' ? $this->username : null]);
            }

            if ($newPassword !== '') {
                $user->forceFill(['password' => Hash::make($newPassword)]);
            }

            $user->save();

            // HasAuthman clears the flag on every password change unless the flag changed in the
            // same save, which it doesn't when it was already on. So set it in a second save.
            if ($newPassword !== '') {
                $mustChange = ($target !== null || $this->passwordMode === 'password') && $this->mustChangePassword;
                $user->forceFill(['must_change_password' => $mustChange])->save();
            }

            $wanted = array_values(array_unique($this->roles));

            if (array_diff($wanted, $current) !== [] || array_diff($current, $wanted) !== []) {
                $user->roles()->sync(Role::query()->whereIn('slug', $wanted)->pluck('id')->all());
                $user->forgetCachedPermissions();
            }

            $userFields->save('admin', $user, $this->fields, $this->extra);

            return $user;
        });

        if ($target === null && $this->passwordMode === 'invite') {
            app(Invitations::class)->send($user);
        }

        if ($target === null) {
            UserCreated::dispatch($user);
        } else {
            UserUpdated::dispatch($user, Audit::diff($before, $user->only($tracked)));
        }

        $wanted = array_values(array_unique($this->roles));
        sort($wanted);

        if ($current !== $wanted) {
            UserRolesChanged::dispatch($user, $current, $wanted);
        }

        if ($target === null) {
            Flux::toast(variant: 'success', text: $this->passwordMode === 'invite'
                ? __('authman::authman.user_created_invited', ['email' => $this->email])
                : __('authman::authman.user_created'));
            $this->redirectRoute('authman.admin.users.edit', ['user' => $user->getKey()], navigate: true);

            return;
        }
        $this->reset('password', 'password_confirmation');
        $this->mustChangePassword = false;
        unset($this->editedUser, $this->recentLogins, $this->recentActivity, $this->hasAccountActions);
        Flux::toast(variant: 'success', text: __('authman::authman.user_saved'));
    }

    public function unlock(): void
    {
        app(Lockout::class)->unlockAccount($this->editable());
        unset($this->editedUser, $this->hasAccountActions);
        Flux::toast(variant: 'success', text: __('authman::authman.account_unlocked'));
    }

    public function resetTwoFactor(): void
    {
        app(DisableTwoFactorAuthentication::class)($this->editable());
        unset($this->editedUser, $this->hasAccountActions);
        Flux::toast(variant: 'success', text: __('authman::authman.user_two_factor_reset'));
    }

    public function resendInvitation(): void
    {
        $user = $this->editable();

        // Only for a pending invitation: otherwise this would hand an admin a password reset.
        if (! $user->hasPendingInvitation()) {
            return;
        }

        app(Invitations::class)->send($user);
        Flux::toast(variant: 'success', text: __('authman::authman.user_invitation_sent', ['email' => $user->getAttribute('email')]));
    }

    /**
     * The edited user, refused unless the signed-in admin may manage them.
     */
    private function target(string $key): Model&AuthmanUser
    {
        $target = Users::find($key) ?? abort(404);
        abort_if(app(UserGuard::class)->cannotManage(Users::actor(), $target) !== null, 403);

        return $target;
    }

    private function editable(): Model&AuthmanUser
    {
        $this->authorize('authman.users.update');
        abort_if($this->userId === null, 404);

        return $this->target($this->userId);
    }

    public function render(): View
    {
        return $this->view()
            ->layout((string) config('authman.layouts.app'))
            ->title(__($this->userId === null ? 'authman::authman.user_new' : 'authman::authman.user_edit'));
    }
};
