<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
        <title>500 - Server Error | {{ config('app.name') }}</title>
    </head>
    <body class="min-h-screen bg-white antialiased dark:bg-zinc-900">
        <div class="flex min-h-screen flex-col items-center justify-center gap-6 p-6 md:p-10">
            <div class="flex w-full max-w-md flex-col items-center gap-6 text-center">
                <div class="flex flex-col items-center gap-4">
                    <div class="flex h-24 w-24 items-center justify-center rounded-full bg-red-100 dark:bg-red-900/20">
                        <svg class="h-12 w-12 text-red-600 dark:text-red-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                        </svg>
                    </div>
                    <div class="flex flex-col gap-2">
                        <h1 class="text-6xl font-bold text-gray-900 dark:text-white">500</h1>
                        <h2 class="text-2xl font-semibold text-gray-700 dark:text-gray-300">Server Error</h2>
                        <p class="text-gray-600 dark:text-gray-400">
                            Something went wrong on our end. We're working to fix it. Please try again later.
                        </p>
                    </div>
                </div>

                <div class="flex flex-col gap-3 w-full">
                    <button onclick="window.location.reload()" class="inline-flex items-center justify-center rounded-md bg-primary px-4 py-2 text-sm font-medium text-white hover:bg-primary/90 focus:outline-none focus:ring-2 focus:ring-primary focus:ring-offset-2">
                        Try Again
                    </button>
                    <a href="{{ url('/login') }}" class="inline-flex items-center justify-center rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700">
                        Return to Login
                    </a>
                </div>
            </div>
        </div>
    </body>
</html>
