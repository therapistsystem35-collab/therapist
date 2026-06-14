<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">
        <link rel="stylesheet" href="{{ asset('css/errors.css') }}?v={{ @filemtime(public_path('css/errors.css')) ?: time() }}">
        <title>@yield('title') | {{ config('app.name') }}</title>
    </head>
    <body>
        <div class="error-page">
            <div class="error-card">
                <div class="error-card__icon-wrap @yield('iconTone', 'error-card__icon-wrap--info')">
                    @yield('icon')
                </div>

                <div class="error-card__body">
                    <p class="error-card__code">@yield('code')</p>
                    <h1 class="error-card__title">@yield('heading')</h1>
                    <p class="error-card__message">@yield('message')</p>
                </div>

                <div class="error-card__actions">
                    @yield('actions')
                </div>
            </div>
        </div>
    </body>
</html>
