<?php

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithPagination;
use VmEngine\Authman\Models\Activity;
use VmEngine\Authman\Models\LoginAttempt;

/**
 * <livewire:authman::account-activity />: the signed-in user's recent sign-ins and their own
 * actions, including those an administrator took while signed in as them.
 */
new class extends Component
{
    use WithPagination;

    /**
     * @return Collection<int, LoginAttempt>
     */
    #[Computed]
    public function signIns(): Collection
    {
        return LoginAttempt::query()->where('user_id', Auth::id())->latest('id')->limit(10)->get();
    }

    #[Computed]
    public function actions(): LengthAwarePaginator
    {
        return Activity::query()->where('user_id', Auth::id())->latest('id')->paginate(15);
    }

    public function render(): View
    {
        return $this->view()
            ->layout((string) config('authman.layouts.app'))
            ->title(__('authman::authman.account_activity_title'));
    }
};
