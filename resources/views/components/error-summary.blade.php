{{-- Every error of the form in one place, so none is missed below the fold. --}}
@if ($errors->any())
    <flux:callout variant="danger" icon="exclamation-circle" role="alert">
        <flux:callout.heading>{{ trans_choice('authman::authman.error_summary', $errors->count(), ['count' => $errors->count()]) }}</flux:callout.heading>
        <flux:callout.text>
            <ul class="list-inside list-disc">
                @foreach (collect($errors->all())->unique() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        </flux:callout.text>
    </flux:callout>
@endif
