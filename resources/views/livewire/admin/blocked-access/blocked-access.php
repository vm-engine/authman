<?php

use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Computed;
use Livewire\Component;
use VmEngine\Authman\Contracts\AuthmanUser;
use VmEngine\Authman\Models\BlockedIp;
use VmEngine\Authman\Support\Lockout;

/**
 * <livewire:authman::admin.blocked-access />: active IP blocks and locked accounts.
 */
new class extends Component
{
    public function mount(): void
    {
        $this->authorize('authman.security.read');
    }

    /**
     * @return Collection<int, BlockedIp>
     */
    #[Computed]
    public function ips(): Collection
    {
        return BlockedIp::query()->where('blocked_until', '>', now())->orderBy('blocked_until')->get();
    }

    /**
     * @return Collection<int, Model>
     */
    #[Computed]
    public function lockedUsers(): Collection
    {
        /** @var class-string<Model> $model */
        $model = config('auth.providers.users.model');

        return $model::query()->where('blocked_until', '>', now())->orderBy('blocked_until')->get();
    }

    public function unblockIp(string $token): void
    {
        $this->authorize('authman.security.update');

        $id = BlockedIp::validateDeleteToken($token);
        $row = $id === false ? null : BlockedIp::query()->find($id);

        if (! $row instanceof BlockedIp) {
            Flux::toast(variant: 'danger', text: __('authman::authman.invalid_delete_token'));

            return;
        }

        app(Lockout::class)->unblockIp((string) $row->ip_address);
        Flux::toast(variant: 'success', text: __('authman::authman.ip_unblocked'));
    }

    public function unlockUser(string $token): void
    {
        $this->authorize('authman.security.update');

        /** @var class-string<Model> $model */
        $model = config('auth.providers.users.model');
        $id = method_exists($model, 'validateDeleteToken') ? $model::validateDeleteToken($token) : false;
        $user = $id === false ? null : $model::query()->find($id);

        if (! $user instanceof AuthmanUser) {
            Flux::toast(variant: 'danger', text: __('authman::authman.invalid_delete_token'));

            return;
        }

        // Failures are counted per login typed, so clear both the email and the username.
        foreach (array_filter([$user->getAttribute('email'), $user->getAttribute('username')]) as $login) {
            app(Lockout::class)->clearLogin($user, (string) $login);
        }

        Flux::toast(variant: 'success', text: __('authman::authman.account_unlocked'));
    }

    public function render(): View
    {
        return $this->view()
            ->layout((string) config('authman.layouts.app'))
            ->title(__('authman::authman.blocked_title'));
    }
};
