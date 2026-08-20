<x-layouts.auth>
    <div class="flex flex-col gap-6">
        <x-auth-header
            :title="__('Confirm password')"
            :description="__('This is a secure area of the application. Please confirm your password before continuing.')"
        />

        <x-auth-session-status class="text-center" :status="session('status')" />

        <form method="POST" action="{{ route('password.confirm.store') }}" class="flex flex-col gap-6" x-data="{ submitting: false }" x-on:submit="submitting = true">
            @csrf

            <flux:input
                name="password"
                :label="__('Password')"
                type="password"
                required
                autocomplete="current-password"
                :placeholder="__('Password')"
                viewable
            />

            <flux:button variant="primary" type="submit" class="w-full" data-test="confirm-password-button" :loading="false" x-bind:disabled="submitting">
                <span x-show="! submitting">{{ __('Confirm') }}</span>
                <span x-show="submitting" x-cloak class="inline-flex w-full items-center justify-center px-2">
                    <x-heartbeat-loader size="md" variant="on-primary" />
                </span>
            </flux:button>
        </form>
    </div>
</x-layouts.auth>
