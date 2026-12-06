<?php

use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use VmEngine\Authman\Events\RoleDeleted;
use VmEngine\Authman\Livewire\Concerns\HasActiveFilters;
use VmEngine\Authman\Models\Role;
use VmEngine\WireUtil\RemembersQueryParams;
use VmEngine\WireUtil\WithSortablePagination;

/**
 * <livewire:authman::admin.roles />: role list with user counts; delete by token.
 */
new class extends Component
{
    use HasActiveFilters, RemembersQueryParams, WithPagination, WithSortablePagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public function mount(): void
    {
        $this->authorize('authman.roles.read');
    }

    /**
     * @return list<string>
     */
    protected function rememberedParams(): array
    {
        return ['search'];
    }

    /**
     * @return list<string>
     */
    protected function allowedSortFields(): array
    {
        return ['id', 'name', 'slug', 'users_count'];
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search');
        $this->forgetRememberedParams();
        $this->resetPage();
    }

    #[Computed]
    public function roles(): LengthAwarePaginator
    {
        return Role::query()
            ->withCount('users')
            ->with('inherits')
            ->when($this->search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('name', 'like', '%'.$this->search.'%')
                ->orWhere('slug', 'like', '%'.$this->search.'%')))
            ->orderBy($this->validatedSortField(), $this->validatedSortDirection())
            ->paginate($this->validatedPerPage());
    }

    public function delete(string $token): void
    {
        $this->authorize('authman.roles.delete');

        $id = Role::validateDeleteToken($token);
        $role = $id === false ? null : Role::query()->find($id);

        if (! $role instanceof Role) {
            Flux::toast(variant: 'danger', text: __('authman::authman.invalid_delete_token'));

            return;
        }

        $blocker = $role->deletionBlocker();

        if ($blocker !== null) {
            Flux::toast(variant: 'danger', text: __($blocker));

            return;
        }

        $role->forgetCachedPermissions();
        $role->delete();
        RoleDeleted::dispatch($role);
        Flux::toast(variant: 'success', text: __('authman::authman.role_deleted'));
    }

    public function render(): View
    {
        return $this->view()
            ->layout((string) config('authman.layouts.app'))
            ->title(__('authman::authman.roles_title'));
    }
};
