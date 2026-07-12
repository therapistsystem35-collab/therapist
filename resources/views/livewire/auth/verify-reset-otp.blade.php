<x-layouts.auth>
    <div class="flex flex-col gap-6">
        <x-auth-header :title="__('Enter the 6-digit code')" :description="__('We sent a code to your WhatsApp number.')" />

        <!-- Session Status -->


        <x-auth-session-status class="text-center" :status="session('status')" />

        <form method="POST" action="{{ route('password.otp.verify') }}" class="flex flex-col gap-6">
            @csrf

            <flux:input
                name="otp"
                :label="__('Verification code')"
                type="text"
                inputmode="numeric"
                maxlength="6"
                autocomplete="one-time-code"
                required
                autofocus
                placeholder="000000"
            />

            @error('otp')
                <p class="text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
            @enderror

            <flux:button variant="primary" type="submit" class="w-full">
                {{ __('Verify') }}
            </flux:button>
        </form>

        <div class="space-x-1 rtl:space-x-reverse text-center text-sm text-zinc-400">
            <span>{{ __("Didn't receive it?") }}</span>
            <form action="{{ route('password.otp.resend') }}" method="POST" class="inline">
                @csrf
                <button type="submit" class="text-sm font-medium text-zinc-400 underline decoration-zinc-400/50 underline-offset-4 hover:text-zinc-300">
                    {{ __('Resend') }}
                </button>
            </form>
        </div>
    </div>
</x-layouts.auth>
