<?php

use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use VmEngine\Authman\Contracts\AuthmanUser;
use VmEngine\Authman\Livewire\Concerns\HasActiveFilters;
use VmEngine\Authman\Livewire\Concerns\WithOtpProtection;
use VmEngine\Authman\Models\Role;
use VmEngine\Authman\Support\Impersonation;
use VmEngine\Authman\Support\UserDeletion;
use VmEngine\Authman\Support\UserFields;
use VmEngine\Authman\Support\UserGuard;
use VmEngine\Authman\Support\Users;
use VmEngine\WireUtil\RemembersQueryParams;
use VmEngine\WireUtil\WithSortablePagination;

/**
 * <livewire:authman::admin.users />: users with filters and a trash; row actions by token.
 */
new class extends Component
{
    use HasActiveFilters, RemembersQueryParams, WithOtpProtection, WithPagination, WithSortablePagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $role = '';

    /** '', active, inactive, invited or locked. */
    #[Url(except: '')]
    public string $status = '';

    /** '', yes or no. */
    #[Url(except: '')]
    public string $verified = '';

    /** '', yes or no. */
    #[Url(except: '')]
    public string $twoFactor = '';

    #[Url(except: false)]
    public bool $deleted = false;

    /** @var array<string, string> filters on declared fields, by field key */
    #[Url(except: [])]
    public array $fieldFilters = [];

    public function mount(): void
    {
        $this->authorize('authman.users.read');
    }

    /**
     * @return list<string>
     */
    protected function rememberedParams(): array
    {
        return ['search', 'role', 'status', 'verified', 'twoFactor', 'deleted', 'fieldFilters'];
    }

    /**
     * @return list<string>
     */
    protected function allowedSortFields(): array
    {
        return ['id', 'name', 'email', 'created_at', 'last_login_at'];
    }

    public function updated(string $property): void
    {
        if (in_array(Str::before($property, '.'), $this->rememberedParams(), true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'role', 'status', 'verified', 'twoFactor', 'deleted', 'fieldFilters');
        $this->forgetRememberedParams();
        $this->resetPage();
    }

    /**
     * The row actions this admin may use, checked once per render rather than once per row
     * (every Gate check queries the permission manager).
     *
     * @return array{update: bool, permissions: bool, delete: bool, force_delete: bool, impersonate: bool}
     */
    #[Computed]
    public function can(): array
    {
        $actor = Users::actor();

        return [
            'update' => Gate::forUser($actor)->allows('authman.users.update'),
            'permissions' => Gate::forUser($actor)->allows('authman.users.permissions'),
            'delete' => Gate::forUser($actor)->allows('authman.users.delete'),
            'force_delete' => Gate::forUser($actor)->allows('authman.users.force_delete'),
            'impersonate' => Gate::forUser($actor)->allows('authman.users.impersonate'),
        ];
    }

    #[Computed]
    public function superAdminSlug(): string
    {
        return app(UserGuard::class)->superAdminSlug();
    }

    #[Computed]
    public function softDeletes(): bool
    {
        return Users::softDeletes();
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    #[Computed]
    public function roleOptions(): array
    {
        return Role::query()->orderBy('name')->get()
            ->map(fn (Role $role): array => ['value' => (string) $role->slug, 'label' => (string) $role->name])
            ->values()
            ->all();
    }

    /**
     * @return array<string, array{label: string, type: string, rules: list<mixed>, options: list<array{value: string, label: string}>, on: list<string>, list: bool}>
     */
    #[Computed]
    public function listedFields(): array
    {
        return app(UserFields::class)->listed();
    }

    #[Computed]
    public function users(): LengthAwarePaginator
    {
        $query = Users::query($this->deleted && $this->softDeletes)
            ->with('roles')
            ->withExists(['invitations as invited' => fn (Builder $query) => $query->pending()])
            ->when($this->search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('name', 'like', '%'.$this->search.'%')
                ->orWhere('email', 'like', '%'.$this->search.'%')
                ->orWhere('username', 'like', '%'.$this->search.'%')))
            ->when($this->role !== '', fn (Builder $query) => $query->whereHas('roles', fn (Builder $query) => $query->where('slug', $this->role)))
            ->when(in_array($this->status, ['active', 'inactive'], true), fn (Builder $query) => $query->where('status', $this->status))
            ->when($this->status === 'locked', fn (Builder $query) => $query->where('blocked_until', '>', now()))
            ->when($this->status === 'invited', fn (Builder $query) => $query->whereHas('invitations', fn (Builder $query) => $query->pending()))
            ->when($this->verified !== '', fn (Builder $query) => $this->verified === 'yes' ? $query->whereNotNull('email_verified_at') : $query->whereNull('email_verified_at'))
            ->when($this->twoFactor !== '', fn (Builder $query) => $this->twoFactor === 'yes' ? $query->whereNotNull('two_factor_confirmed_at') : $query->whereNull('two_factor_confirmed_at'));

        foreach ($this->listedFields as $key => $field) {
            $value = (string) ($this->fieldFilters[$key] ?? '');

            if ($value === '' || $field['type'] === 'date') {
                continue;
            }

            if ($field['type'] === 'select') {
                $query->where($key, $value);
            } elseif ($field['type'] === 'multi-select') {
                $query->whereJsonContains($key, $value);
            } elseif ($field['type'] === 'switch') {
                $query->where($key, $value === 'yes');
            } else {
                $query->where($key, 'like', '%'.$value.'%');
            }
        }

        return $query->orderBy($this->validatedSortField(), $this->validatedSortDirection())->paginate($this->validatedPerPage());
    }

    public function delete(string $token): void
    {
        $this->authorize('authman.users.delete');
        $user = Users::fromToken($token);

        if ($user === null) {
            Flux::toast(variant: 'danger', text: __('authman::authman.invalid_delete_token'));

            return;
        }

        $refusal = app(UserGuard::class)->cannotRemove(Users::actor(), $user);

        if ($refusal !== null) {
            Flux::toast(variant: 'danger', text: __($refusal));

            return;
        }

        if ($this->softDeletes) {
            app(UserDeletion::class)->delete($user);
            Flux::toast(variant: 'success', text: __('authman::authman.user_deleted'));

            return;
        }

        // No trash to restore from: deleting is for good, so it gets the permanent-delete checks.
        if ($this->ensureOtpVerified()) {
            $this->deleteForGood($user);
        }
    }

    public function restore(string $token): void
    {
        $this->authorize('authman.users.delete');
        $user = Users::fromToken($token, onlyDeleted: true);

        if ($user === null) {
            Flux::toast(variant: 'danger', text: __('authman::authman.invalid_delete_token'));

            return;
        }

        $refusal = app(UserGuard::class)->cannotManage(Users::actor(), $user);

        if ($refusal === null) {
            $refusal = app(UserDeletion::class)->restore($user);
        }

        Flux::toast(
            variant: $refusal === null ? 'success' : 'danger',
            text: __($refusal ?? 'authman::authman.user_restored'),
        );
    }

    public function forceDelete(string $token): void
    {
        $this->authorize('authman.users.force_delete');

        if (! $this->ensureOtpVerified()) {
            return;
        }

        $user = Users::fromToken($token, onlyDeleted: true);

        if ($user === null) {
            Flux::toast(variant: 'danger', text: __('authman::authman.invalid_delete_token'));

            return;
        }

        $refusal = app(UserGuard::class)->cannotManage(Users::actor(), $user);

        if ($refusal !== null) {
            Flux::toast(variant: 'danger', text: __($refusal));

            return;
        }

        $this->deleteForGood($user);
    }

    public function impersonate(string $token): void
    {
        $this->authorize('authman.users.impersonate');
        $target = Users::fromToken($token);

        if ($target === null) {
            Flux::toast(variant: 'danger', text: __('authman::authman.invalid_delete_token'));

            return;
        }

        $actor = Users::actor();
        $refusal = app(Impersonation::class)->refusal($actor, $target);

        if ($refusal !== null) {
            Flux::toast(variant: 'danger', text: __($refusal));

            return;
        }

        app(Impersonation::class)->start($actor, $target);
        $this->redirect(Fortify::redirects('login'));
    }

    private function deleteForGood(Model&AuthmanUser $user): void
    {
        $blocking = app(UserDeletion::class)->forceDelete($user);

        if ($blocking !== []) {
            Flux::toast(variant: 'danger', text: __('authman::authman.user_force_delete_blocked', ['tables' => implode(', ', $blocking)]));

            return;
        }

        Flux::toast(variant: 'success', text: __('authman::authman.user_force_deleted'));
    }

    public function render(): View
    {
        return $this->view()
            ->layout((string) config('authman.layouts.app'))
            ->title(__('authman::authman.users_title'));
    }
};
