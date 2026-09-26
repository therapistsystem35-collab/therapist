<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover" />
        @include('partials.favicon')
        <link rel="stylesheet" href="{{ asset('css/errors.css') }}?v={{ @filemtime(public_path('css/errors.css')) ?: time() }}">
        <title>@yield('title') | {{ config('app.name') }}</title>
    </head>
    <body class="theralink-error-body">
        <div class="error-page" role="main">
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
