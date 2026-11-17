<div class="flex flex-col gap-6">
    <x-authman::auth-header
        :title="__('authman::authman.verify_identity_title')"
        :description="$method === 'app' ? __('authman::authman.verify_identity_app') : __('authman::authman.verify_identity_email')"
    />

    <form
        wire:submit="verify"
        class="flex flex-col gap-6"
    >
        <div class="flex justify-center">
            <flux:otp
                wire:model="code"
                length="6"
                :label="__('authman::authman.otp_label')"
                label:sr-only
            />
        </div>

        <flux:error name="code" />

        <flux:button
            variant="primary"
            type="submit"
            class="w-full"
        >{{ __('Continue') }}</flux:button>
    </form>

    @if ($method === 'email')
        <div class="text-center">
            <flux:button
                variant="ghost"
                size="sm"
                wire:click="resend"
            >{{ __('authman::authman.otp_resend') }}</flux:button>
        </div>
    @endif
</div>
