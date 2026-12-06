<?php

use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use VmEngine\Authman\Enums\ActivityEvent;
use VmEngine\Authman\Livewire\Concerns\HasActiveFilters;
use VmEngine\Authman\Models\Activity;
use VmEngine\Authman\Support\Users;
use VmEngine\WireUtil\RemembersQueryParams;
use VmEngine\WireUtil\WithSortablePagination;

/**
 * <livewire:authman::admin.activity />: the activity log, newest first, with filters and a
 * details dialog. Entries are never edited or deleted here.
 */
new class extends Component
{
    use HasActiveFilters, RemembersQueryParams, WithPagination, WithSortablePagination;

    /** Key of a user the entries involve (actor, impersonator or subject); '' for anyone. */
    #[Url(except: '')]
    public string $user = '';

    /** An ActivityEvent group, or ''. */
    #[Url(except: '')]
    public string $group = '';

    #[Url(except: '')]
    public string $subjectType = '';

    /** Y-m-d or ''. */
    #[Url(except: '')]
    public string $from = '';

    /** Y-m-d or ''. */
    #[Url(except: '')]
    public string $to = '';

    #[Url(except: false)]
    public bool $impersonated = false;

    /** The entry in the details dialog; only showDetails() sets it. */
    #[Locked]
    public ?int $detailsId = null;

    public function mount(): void
    {
        $this->authorize('authman.activity.read');
    }

    /**
     * @return list<string>
     */
    protected function rememberedParams(): array
    {
        return ['user', 'group', 'subjectType', 'from', 'to', 'impersonated'];
    }

    /**
     * @return list<string>
     */
    protected function allowedSortFields(): array
    {
        return ['id', 'created_at'];
    }

    public function updated(string $property): void
    {
        if (in_array($property, $this->rememberedParams(), true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset('user', 'group', 'subjectType', 'from', 'to', 'impersonated');
        $this->forgetRememberedParams();
        $this->resetPage();
    }

    #[Computed]
    public function activities(): LengthAwarePaginator
    {
        $direction = $this->validatedSortDirection();

        return Activity::query()
            ->with(['user', 'impersonator'])
            ->when($this->user !== '', fn (Builder $query) => $query->involving($this->user))
            ->when(in_array($this->group, ActivityEvent::GROUPS, true), fn (Builder $query) => $query->inGroup($this->group))
            ->when($this->subjectType !== '', fn (Builder $query) => $query->where('subject_type', $this->subjectType))
            ->when($this->validDate($this->from), fn (Builder $query, string $from) => $query->where('created_at', '>=', $from.' 00:00:00'))
            ->when($this->validDate($this->to), fn (Builder $query, string $to) => $query->where('created_at', '<=', $to.' 23:59:59'))
            ->when($this->impersonated, fn (Builder $query) => $query->whereNotNull('impersonator_id'))
            ->orderBy('created_at', $direction)
            ->orderBy('id', $direction)
            ->paginate($this->validatedPerPage());
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    #[Computed]
    public function groupOptions(): array
    {
        return array_map(
            fn (string $group): array => ['value' => $group, 'label' => __('authman::authman.activity_group_'.$group)],
            ActivityEvent::GROUPS,
        );
    }

    /**
     * Record types present in the log.
     *
     * @return list<array{value: string, label: string}>
     */
    #[Computed]
    public function subjectTypes(): array
    {
        return Activity::query()->whereNotNull('subject_type')->distinct()->orderBy('subject_type')->pluck('subject_type')
            ->map(fn (mixed $type): array => ['value' => (string) $type, 'label' => Activity::typeLabel((string) $type)])
            ->values()
            ->all();
    }

    #[Computed]
    public function canEditUsers(): bool
    {
        return Gate::allows('authman.users.update');
    }

    #[Computed]
    public function details(): ?Activity
    {
        return $this->detailsId === null ? null : Activity::query()->with(['user', 'impersonator'])->find($this->detailsId);
    }

    public function showDetails(int $id): void
    {
        $this->authorize('authman.activity.read');
        $this->detailsId = $id;
        Flux::modal('activity-details')->show();
    }

    /**
     * Users matching a name or email, for the user filter.
     *
     * @return list<array{value: string, label: string}>
     */
    public function searchUsers(string $term): array
    {
        $this->authorize('authman.activity.read');

        return $this->userOptions(Users::query()
            ->where(fn (Builder $query) => $query->where('name', 'like', '%'.$term.'%')->orWhere('email', 'like', '%'.$term.'%'))
            ->orderBy('name')
            ->limit(20));
    }

    /**
     * @param  int|string|array<int, int|string>  $values
     * @return list<array{value: string, label: string}>
     */
    public function loadUsers(int|string|array $values): array
    {
        $this->authorize('authman.activity.read');

        return $this->userOptions(Users::query()->whereKey((array) $values));
    }

    /**
     * @param  Builder<Model>  $query
     * @return list<array{value: string, label: string}>
     */
    private function userOptions(Builder $query): array
    {
        return $query->get()
            ->map(fn (Model $user): array => ['value' => (string) $user->getKey(), 'label' => $user->getAttribute('name').' ('.$user->getAttribute('email').')'])
            ->values()
            ->all();
    }

    private function validDate(string $date): ?string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 ? $date : null;
    }

    public function render(): View
    {
        return $this->view()
            ->layout((string) config('authman.layouts.app'))
            ->title(__('authman::authman.activity_title'));
    }
};
