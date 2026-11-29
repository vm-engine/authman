<div role="status" class="fixed bottom-4 left-1/2 z-50 flex max-w-[calc(100%-2rem)] -translate-x-1/2 items-center gap-3 rounded-full bg-amber-400 py-1.5 ps-4 pe-1.5 text-sm font-medium text-amber-950 shadow-lg">
    <flux:icon.user-circle variant="mini" class="shrink-0" />
    <span class="truncate">{{ __('authman::authman.impersonating_as', ['name' => $name]) }}</span>
    <form method="POST" action="{{ route('authman.impersonation.stop') }}" class="shrink-0">
        @csrf
        <flux:button type="submit" size="sm" class="rounded-full">{{ __('authman::authman.impersonation_stop') }}</flux:button>
    </form>
</div>
