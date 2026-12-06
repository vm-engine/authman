<div class="flex flex-col gap-6">
    <x-authman::auth-header
        :title="__('authman::authman.otp_title')"
        :description="__('authman::authman.otp_description', ['email' => $this->maskedEmail])"
    />

    <form
        wire:submit="verify"
        class="flex flex-col gap-3"
        x-data
        x-init="$nextTick(() => $el.querySelector('input')?.focus())"
    >
        {{-- The boxes stay centered; the error is shown once, below them. --}}
        <div class="flex justify-center [&_[data-flux-error]]:hidden">
            <flux:otp
                wire:model="code"
                length="6"
                :label="__('authman::authman.otp_label')"
                label:sr-only
            >
                @for ($i = 0; $i < 6; $i++)
                    <flux:otp.input class="w-11!" class:input="px-0! py-3 text-center border-zinc-400 dark:border-zinc-500" />
                @endfor
            </flux:otp>
        </div>

        <flux:error name="code" class="text-center" />

        <flux:button
            variant="primary"
            type="submit"
            class="mt-3 w-full"
        >{{ __('Continue') }}</flux:button>
    </form>

    <div
        class="flex flex-col items-center gap-2 text-sm"
        x-data="{ wait: 0, timer: null }"
        x-on:authman-otp-sent.window="wait = 30; clearInterval(timer); timer = setInterval(() => { if (--wait <= 0) clearInterval(timer) }, 1000)"
    >
        <flux:link
            as="button"
            type="button"
            wire:click="resend"
            x-bind:class="wait > 0 && 'pointer-events-none opacity-60'"
            x-bind:disabled="wait > 0"
        >
            <span x-show="wait <= 0">{{ __('authman::authman.otp_resend') }}</span>
            <span x-show="wait > 0" x-cloak x-text="@js(__('authman::authman.otp_resend_in', ['seconds' => ':s'])).replace(':s', wait)"></span>
        </flux:link>

        <flux:link :href="route('login')">{{ __('authman::authman.back_to_login') }}</flux:link>
    </div>
</div>
