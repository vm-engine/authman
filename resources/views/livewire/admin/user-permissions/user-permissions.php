<?php

use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use VmEngine\Authman\Contracts\AuthmanUser;
use VmEngine\Authman\Support\PermissionCatalog;
use VmEngine\Authman\Support\Translate;
use VmEngine\Authman\Support\UserGuard;
use VmEngine\Authman\Support\UserPermissions;
use VmEngine\Authman\Support\Users;

/**
 * <livewire:authman::admin.user-permissions />: one user's allow/deny on top of their roles.
 */
new class extends Component
{
    #[Locked]
    public string $userId = '';

    #[Locked]
    public string $userName = '';

    /** @var list<array{ability: string, effect: string, expires_at: string}> */
    public array $overrides = [];

    public function mount(string $user): void
    {
        $this->authorize('authman.users.permissions');
        $target = $this->target($user);
        $this->userId = (string) $target->getKey();
        $this->userName = (string) $target->getAttribute('name');
        $this->overrides = app(UserPermissions::class)->overrides($target);
    }

    /**
     * @return list<array{name: string, slug: string, actions: list<string>, resources: list<array{key: string, label: string, abilities: array<string, string>}>}>
     */
    #[Computed]
    public function groups(): array
    {
        return app(PermissionCatalog::class)->groups();
    }

    /**
     * @return list<string>
     */
    #[Computed]
    public function fromRoles(): array
    {
        return app(UserPermissions::class)->fromRoles($this->target($this->userId));
    }

    /**
     * Next state of a cell: from roles → allowed → denied → from roles.
     */
    public function cycle(string $ability): void
    {
        abort_unless(in_array($ability, app(PermissionCatalog::class)->abilities(), true), 404);

        foreach ($this->overrides as $index => $override) {
            if ($override['ability'] !== $ability) {
                continue;
            }

            if ($override['effect'] === 'allow') {
                $this->overrides[$index]['effect'] = 'deny';
            } else {
                $this->remove($index);
            }

            return;
        }

        $this->overrides[] = ['ability' => $ability, 'effect' => 'allow', 'expires_at' => ''];
    }

    public function remove(int $index): void
    {
        unset($this->overrides[$index]);
        $this->overrides = array_values($this->overrides);
    }

    public function save(): void
    {
        $this->authorize('authman.users.permissions');
        $target = $this->target($this->userId);

        $this->validate([
            'overrides' => ['array'],
            'overrides.*.ability' => ['required', 'string', Rule::in(app(PermissionCatalog::class)->abilities())],
            'overrides.*.effect' => ['required', Rule::in(['allow', 'deny'])],
            'overrides.*.expires_at' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
        ]);

        // A new allow must be an ability the actor holds; denies and existing allows are fine.
        $allowedBefore = array_column(array_filter(app(UserPermissions::class)->overrides($target), fn (array $override): bool => $override['effect'] === 'allow'), 'ability');
        $newAllows = array_diff(array_column(array_filter($this->overrides, fn (array $override): bool => $override['effect'] === 'allow'), 'ability'), $allowedBefore);
        $refusal = app(UserGuard::class)->cannotGrant(Users::actor(), array_values($newAllows));

        if ($refusal !== null) {
            $this->addError('overrides', __($refusal));

            return;
        }

        app(UserPermissions::class)->save($target, $this->overrides);
        $this->overrides = app(UserPermissions::class)->overrides($target);
        Flux::toast(variant: 'success', text: __('authman::authman.user_permissions_saved'));
    }

    /**
     * The user, refused for your own account and (unless you're one) for super admins.
     */
    private function target(string $key): Model&AuthmanUser
    {
        $target = Users::find($key) ?? abort(404);
        $refusal = app(UserGuard::class)->cannotEditPermissions(Users::actor(), $target);
        abort_if($refusal !== null, 403, $refusal === null ? '' : Translate::line($refusal));

        return $target;
    }

    public function render(): View
    {
        return $this->view()
            ->layout((string) config('authman.layouts.app'))
            ->title(__('authman::authman.user_permissions_title', ['name' => $this->userName]));
    }
};
