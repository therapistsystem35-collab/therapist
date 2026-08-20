<x-layouts.auth>
    <div class="mt-4 flex flex-col gap-6">
        <flux:text class="text-center">
            {{ __('Please verify your email address by clicking on the link we just emailed to you.') }}
        </flux:text>

        @if (session('status') == 'verification-link-sent')
            <flux:text class="text-center font-medium !dark:text-green-400 !text-green-600">
                {{ __('A new verification link has been sent to the email address you provided during registration.') }}
            </flux:text>
        @endif

        <div class="flex flex-col items-center justify-between space-y-3">
            <form method="POST" action="{{ route('verification.send') }}" x-data="{ submitting: false }" x-on:submit="submitting = true">
                @csrf
                <flux:button type="submit" variant="primary" class="w-full" :loading="false" x-bind:disabled="submitting">
                    <span x-show="! submitting">{{ __('Resend verification email') }}</span>
                    <span x-show="submitting" x-cloak class="inline-flex w-full items-center justify-center px-2">
                        <x-heartbeat-loader size="md" variant="on-primary" />
                    </span>
                </flux:button>
            </form>

            <form method="POST" action="{{ route('logout') }}" x-data="{ submitting: false }" x-on:submit="submitting = true">
                @csrf
                <flux:button variant="ghost" type="submit" class="text-sm cursor-pointer" data-test="logout-button" :loading="false" x-bind:disabled="submitting">
                    <span x-show="! submitting">{{ __('Log out') }}</span>
                    <span x-show="submitting" x-cloak class="inline-flex items-center justify-center">
                        <x-heartbeat-loader size="sm" />
                    </span>
                </flux:button>
            </form>
        </div>
    </div>
</x-layouts.auth>
