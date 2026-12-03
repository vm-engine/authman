<?php

use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use VmEngine\Authman\Contracts\AuthmanUser;
use VmEngine\Authman\Events\ProfileUpdated;
use VmEngine\Authman\Livewire\Concerns\WithUserFields;
use VmEngine\Authman\Support\Audit;
use VmEngine\Authman\Support\EmailChange;
use VmEngine\Authman\Support\UserFields;

/**
 * <livewire:authman::profile />: name, username, email (verified change) and avatar.
 */
new class extends Component
{
    use WithFileUploads, WithUserFields;

    public string $name = '';

    public string $username = '';

    public string $email = '';

    /** @var TemporaryUploadedFile|null */
    public $avatar = null;

    #[Locked]
    public ?string $pendingEmail = null;

    #[Locked]
    public ?string $avatarUrl = null;

    public function mount(): void
    {
        $user = $this->user();
        $this->name = (string) $user->getAttribute('name');
        $this->username = (string) $user->getAttribute('username');
        $this->email = (string) $user->getAttribute('email');
        $this->pendingEmail = $user->getAttribute('pending_email');
        $this->avatarUrl = $user->avatarUrl();
        $this->fillUserFields('profile', $user);
    }

    public function save(): void
    {
        $user = $this->user();
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique($user::class, 'email')->ignore($user->getKey())],
        ];

        if (config('authman.username.enabled')) {
            $rules['username'] = ['nullable', 'string', 'min:3', 'max:50', 'alpha_dash', Rule::unique($user::class, 'username')->ignore($user->getKey())];
        }

        $userFields = app(UserFields::class);
        $validated = $this->validate([...$rules, ...$userFields->rules('profile', $user)], [], $userFields->attributes('profile'));

        $tracked = ['name', 'username', ...array_keys($userFields->fields('profile'))];
        $before = $user->only($tracked);

        DB::transaction(function () use ($user, $validated, $userFields): void {
            $user->forceFill(['name' => $validated['name']]);

            if (config('authman.username.enabled')) {
                $user->forceFill(['username' => ($validated['username'] ?? '') !== '' ? $validated['username'] : null]);
            }

            $user->save();
            $userFields->save('profile', $user, $this->fields, $this->extra);
        });

        if (strcasecmp($validated['email'], (string) $user->getAttribute('email')) !== 0) {
            app(EmailChange::class)->request($user, $validated['email']);
            $this->pendingEmail = $validated['email'];
            $this->email = (string) $user->getAttribute('email');
            Flux::toast(text: __('authman::authman.email_change_sent', ['email' => $validated['email']]));
        } else {
            Flux::toast(variant: 'success', text: __('authman::authman.profile_saved'));
        }

        ProfileUpdated::dispatch($user, Audit::diff($before, $user->only($tracked)));
    }

    public function cancelEmailChange(): void
    {
        app(EmailChange::class)->cancel($this->user());
        $this->pendingEmail = null;
    }

    public function saveAvatar(): void
    {
        $maxDimension = (int) config('authman.avatar.max_dimension', 1024);
        $this->validate(['avatar' => [
            'required', 'image', 'mimes:png,jpg,jpeg,webp',
            'max:'.(int) config('authman.avatar.max_kb', 2048),
            "dimensions:max_width={$maxDimension},max_height={$maxDimension}",
        ]]);

        $user = $this->user();
        $disk = (string) config('authman.avatar.disk', 'public');
        $previous = $user->getAttribute('avatar_path');
        $path = $this->avatar->store((string) config('authman.avatar.directory', 'avatars'), $disk);

        $user->forceFill(['avatar_path' => $path])->save();

        if (is_string($previous)) {
            Storage::disk($disk)->delete($previous);
        }

        $this->reset('avatar');
        $this->avatarUrl = $user->avatarUrl();
        Flux::toast(variant: 'success', text: __('authman::authman.avatar_saved'));
    }

    public function removeAvatar(): void
    {
        $user = $this->user();
        $previous = $user->getAttribute('avatar_path');

        if (is_string($previous)) {
            Storage::disk((string) config('authman.avatar.disk', 'public'))->delete($previous);
        }

        $user->forceFill(['avatar_path' => null])->save();
        $this->avatarUrl = null;
        Flux::toast(variant: 'success', text: __('authman::authman.avatar_removed'));
    }

    private function user(): Model&AuthmanUser
    {
        $user = Auth::user();
        abort_unless($user instanceof Model && $user instanceof AuthmanUser, 403);

        return $user;
    }

    public function render(): View
    {
        return $this->view()
            ->layout((string) config('authman.layouts.app'))
            ->title(__('authman::authman.profile_title'));
    }
};
