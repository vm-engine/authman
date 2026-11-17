<div class="flex flex-col gap-6">
    <x-authman::auth-header
        :title="__('authman::authman.otp_title')"
        :description="__('authman::authman.otp_description')"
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

    <div class="text-center text-sm">
        <flux:button
            variant="ghost"
            size="sm"
            wire:click="resend"
        >{{ __('authman::authman.otp_resend') }}</flux:button>
    </div>
</div>
