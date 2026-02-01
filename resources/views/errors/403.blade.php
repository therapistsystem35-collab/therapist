<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
        <title>403 - Forbidden | {{ config('app.name') }}</title>
    </head>
    <body class="min-h-screen bg-white antialiased dark:bg-zinc-900">
        <div class="flex min-h-screen flex-col items-center justify-center gap-6 p-6 md:p-10">
            <div class="flex w-full max-w-md flex-col items-center gap-6 text-center">
                <div class="flex flex-col items-center gap-4">
                    <div class="flex h-24 w-24 items-center justify-center rounded-full bg-orange-100 dark:bg-orange-900/20">
                        <svg class="h-12 w-12 text-orange-600 dark:text-orange-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636" />
                        </svg>
                    </div>
                    <div class="flex flex-col gap-2">
                        <h1 class="text-6xl font-bold text-gray-900 dark:text-white">403</h1>
                        <h2 class="text-2xl font-semibold text-gray-700 dark:text-gray-300">Forbidden</h2>
                        <p class="text-gray-600 dark:text-gray-400">
                            You don't have permission to access this resource.
                        </p>
                    </div>
                </div>

                <div class="flex flex-col gap-3 w-full">
                    <a href="{{ route('dashboard') }}" class="inline-flex items-center justify-center rounded-md bg-primary px-4 py-2 text-sm font-medium text-white hover:bg-primary/90 focus:outline-none focus:ring-2 focus:ring-primary focus:ring-offset-2">
                        Go to Dashboard
                    </a>
                    <a href="{{ route('home') }}" class="inline-flex items-center justify-center rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700">
                        Return Home
                    </a>
                </div>
            </div>
        </div>
    </body>
</html>
