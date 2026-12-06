<?php

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use VmEngine\Authman\Enums\LoginChannel;
use VmEngine\Authman\Enums\LoginFailureReason;
use VmEngine\Authman\Livewire\Concerns\HasActiveFilters;
use VmEngine\Authman\Models\LoginAttempt;
use VmEngine\Authman\Support\GeoIp;
use VmEngine\WireUtil\RemembersQueryParams;
use VmEngine\WireUtil\WithSortablePagination;

/**
 * <livewire:authman::admin.sign-in-attempts />: login_attempts, newest first, with filters.
 */
new class extends Component
{
    use HasActiveFilters, RemembersQueryParams, WithPagination, WithSortablePagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $channel = '';

    /** '', 'success' or 'failure'. */
    #[Url(except: '')]
    public string $result = '';

    #[Url(except: '')]
    public string $reason = '';

    /** ISO country code, or ''. */
    #[Url(except: '')]
    public string $country = '';

    /** Y-m-d or ''. */
    #[Url(except: '')]
    public string $from = '';

    /** Y-m-d or ''. */
    #[Url(except: '')]
    public string $to = '';

    public function mount(): void
    {
        $this->authorize('authman.security.read');
    }

    /**
     * @return list<string>
     */
    protected function rememberedParams(): array
    {
        return ['search', 'channel', 'result', 'reason', 'country', 'from', 'to'];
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
        $this->reset('search', 'channel', 'result', 'reason', 'country', 'from', 'to');
        $this->forgetRememberedParams();
        $this->resetPage();
    }

    #[Computed]
    public function attempts(): LengthAwarePaginator
    {
        return LoginAttempt::query()
            ->with('user')
            ->when($this->search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('login', 'like', '%'.$this->search.'%')
                ->orWhere('ip_address', 'like', '%'.$this->search.'%')))
            ->when(LoginChannel::tryFrom($this->channel), fn ($query, LoginChannel $channel) => $query->where('channel', $channel))
            ->when($this->result !== '', fn ($query) => $query->where('succeeded', $this->result === 'success'))
            ->when(LoginFailureReason::tryFrom($this->reason), fn ($query, LoginFailureReason $reason) => $query->where('failure_reason', $reason))
            ->when($this->country !== '', fn ($query) => $query->where('country_code', $this->country))
            ->when($this->validDate($this->from), fn ($query, string $from) => $query->where('created_at', '>=', $from.' 00:00:00'))
            ->when($this->validDate($this->to), fn ($query, string $to) => $query->where('created_at', '<=', $to.' 23:59:59'))
            ->orderBy($this->validatedSortField() === 'id' ? 'created_at' : $this->validatedSortField(), $this->validatedSortDirection())
            ->orderByDesc('id')
            ->paginate($this->validatedPerPage());
    }

    /**
     * Countries present in the log.
     *
     * @return list<array{value: string, label: string}>
     */
    #[Computed]
    public function countries(): array
    {
        return LoginAttempt::query()->whereNotNull('country_code')->distinct()->pluck('country_code')
            ->map(fn (mixed $code): array => ['value' => (string) $code, 'label' => GeoIp::countryName((string) $code)])
            ->sortBy('label')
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
            ->title(__('authman::authman.attempts_title'));
    }
};
