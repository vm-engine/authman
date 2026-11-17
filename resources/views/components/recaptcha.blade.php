@if (config('authman.recaptcha.enabled'))
    @once
        <script
            src="https://www.google.com/recaptcha/api.js"
            async
            defer
            nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}"
        ></script>
    @endonce

    <div
        class="g-recaptcha"
        data-sitekey="{{ config('authman.recaptcha.site_key') }}"
    ></div>

    @error('recaptcha')
        <flux:text color="red">{{ $message }}</flux:text>
    @enderror
@endif
