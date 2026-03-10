<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
        <title>429 - Too Many Requests | {{ config('app.name') }}</title>
    </head>
    <body class="min-h-screen bg-white antialiased dark:bg-zinc-900">
        <div class="flex min-h-screen flex-col items-center justify-center gap-6 p-6 md:p-10">
            <div class="flex w-full max-w-md flex-col items-center gap-6 text-center">
                <div class="flex flex-col items-center gap-4">
                    <div class="flex h-24 w-24 items-center justify-center rounded-full bg-purple-100 dark:bg-purple-900/20">
                        <svg class="h-12 w-12 text-purple-600 dark:text-purple-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                    <div class="flex flex-col gap-2">
                        <h1 class="text-6xl font-bold text-gray-900 dark:text-white">429</h1>
                        <h2 class="text-2xl font-semibold text-gray-700 dark:text-gray-300">Too Many Requests</h2>
                        <p class="text-gray-600 dark:text-gray-400">
                            You've made too many requests. Please wait a moment before trying again.
                        </p>
                    </div>
                </div>

                <div class="flex flex-col gap-3 w-full">
                    <button onclick="setTimeout(() => window.location.reload(), 5000)" class="inline-flex items-center justify-center rounded-md bg-primary px-4 py-2 text-sm font-medium text-white hover:bg-primary/90 focus:outline-none focus:ring-2 focus:ring-primary focus:ring-offset-2">
                        Wait and Retry
                    </button>
                    <a href="{{ url('/login') }}" class="inline-flex items-center justify-center rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700">
                        Return to Login
                    </a>
                </div>
            </div>
        </div>
    </body>
</html>
