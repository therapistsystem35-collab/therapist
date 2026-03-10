<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
        <title>503 - Service Unavailable | {{ config('app.name') }}</title>
    </head>
    <body class="min-h-screen bg-white antialiased dark:bg-zinc-900">
        <div class="flex min-h-screen flex-col items-center justify-center gap-6 p-6 md:p-10">
            <div class="flex w-full max-w-md flex-col items-center gap-6 text-center">
                <div class="flex flex-col items-center gap-4">
                    <div class="flex h-24 w-24 items-center justify-center rounded-full bg-orange-100 dark:bg-orange-900/20">
                        <svg class="h-12 w-12 text-orange-600 dark:text-orange-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                    </div>
                    <div class="flex flex-col gap-2">
                        <h1 class="text-6xl font-bold text-gray-900 dark:text-white">503</h1>
                        <h2 class="text-2xl font-semibold text-gray-700 dark:text-gray-300">Service Unavailable</h2>
                        <p class="text-gray-600 dark:text-gray-400">
                            We're temporarily down for maintenance. We'll be back shortly.
                        </p>
                    </div>
                </div>

                <div class="flex flex-col gap-3 w-full">
                    <button onclick="window.location.reload()" class="inline-flex items-center justify-center rounded-md bg-primary px-4 py-2 text-sm font-medium text-white hover:bg-primary/90 focus:outline-none focus:ring-2 focus:ring-primary focus:ring-offset-2">
                        Refresh Page
                    </button>
                    <a href="{{ url('/login') }}" class="inline-flex items-center justify-center rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700">
                        Return to Login
                    </a>
                </div>
            </div>
        </div>
    </body>
</html>
