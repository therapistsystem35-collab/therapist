{{--
    404 page. Standalone (does not extend errors.layout) with its own stylesheet and script.
    Everything dynamic comes precomputed from App\Core\ErrorPages\NotFoundPageContext (view composer
    in AppServiceProvider): this view never calls auth() or the database. It never shows the requested
    address, and the only internal page it links to is the primary button. public/js/errors-404.js adds the "Realign the spine" game, the
    Go back button and the neck stretch; without it the page still works (the spine renders aligned
    and those controls stay hidden).
--}}
@php
    /** @var \App\Core\ErrorPages\NotFoundPageContext $notFound */
    $notFound ??= \App\Core\ErrorPages\NotFoundPageContext::guest();
    $stretchSteps = [
        ['key' => 'tilt-right', 'name' => 'Tilt right', 'text' => 'Slowly tilt your right ear toward your right shoulder.'],
        ['key' => 'tilt-left', 'name' => 'Tilt left', 'text' => 'Come back to center, then tilt your left ear toward your left shoulder.'],
        ['key' => 'chin', 'name' => 'Chin to chest', 'text' => 'Gently lower your chin toward your chest and breathe out.'],
        ['key' => 'roll', 'name' => 'Neck roll', 'text' => 'Lift your head and roll it in a slow, gentle circle.'],
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover" />
        <meta name="robots" content="noindex" />
        @include('partials.favicon')
        <link rel="stylesheet" href="{{ asset('css/filament/shared/manrope.css') }}?v={{ @filemtime(public_path('css/filament/shared/manrope.css')) ?: time() }}">
        <link rel="stylesheet" href="{{ asset('css/errors-404.css') }}?v={{ @filemtime(public_path('css/errors-404.css')) ?: time() }}">
        <script defer src="{{ asset('js/errors-404.js') }}?v={{ @filemtime(public_path('js/errors-404.js')) ?: time() }}" nonce="{{ $cspNonce ?? '' }}"></script>
        <title>404 - Page Not Found | {{ config('app.name') }}</title>
    </head>
    <body class="nf-body">
        <main class="nf-page">
            <div class="nf-card">
                <img
                    class="nf-logo"
                    src="{{ asset('Images/Logo-dashboards.svg') }}"
                    alt="TheraLink"
                    width="151"
                    height="40"
                >

                <div
                    class="nf-illustration"
                    data-nf-game
                    data-displaced-count="{{ (int) config('not_found_page.game_displaced_count', 4) }}"
                    data-min-offset="{{ (int) config('not_found_page.game_min_offset', 18) }}"
                    data-max-offset="{{ (int) config('not_found_page.game_max_offset', 30) }}"
                    data-snap-distance="{{ (int) config('not_found_page.game_snap_distance', 7) }}"
                    data-release-snap-distance="{{ (int) config('not_found_page.game_release_snap_distance', 12) }}"
                    data-key-step="{{ (int) config('not_found_page.game_key_step', 4) }}"
                    data-idle-hint-seconds="{{ (int) config('not_found_page.game_idle_hint_seconds', 4) }}"
                >
                    @include('errors.partials.not-found-spine')

                    <div class="nf-game" data-nf-game-panel hidden>
                        <p class="nf-game__help" id="nf-game-help">Drag the loose vertebrae back into line, or press Tab and use the arrow keys.</p>
                        <p class="nf-game__progress" aria-live="polite" data-nf-game-progress></p>
                        <button type="button" class="nf-text-btn" data-nf-game-reset>Reset</button>
                    </div>
                </div>

                <div class="nf-content">
                    <p class="nf-code">Error 404</p>
                    <h1 class="nf-title" tabindex="-1" data-nf-title>This page pulled a muscle.</h1>
                    <p class="nf-message" data-nf-message>The page you are looking for does not exist or has moved. Let's get you back on track.</p>

                    <div class="nf-actions">
                        <a class="nf-btn nf-btn--primary" href="{{ $notFound->homeUrl }}" data-nf-home>{{ $notFound->homeLabel }}</a>
                        <button type="button" class="nf-btn nf-btn--outline" data-nf-back hidden>Go back</button>
                    </div>

                    <div class="nf-stretch" data-nf-stretch data-stretch-seconds="{{ $notFound->stretchSeconds }}" hidden>
                        <button
                            type="button"
                            class="nf-btn nf-btn--soft"
                            data-nf-stretch-toggle
                            aria-expanded="false"
                            aria-controls="nf-stretch-panel"
                        >Try a {{ $notFound->stretchSeconds }} second neck stretch</button>

                        <section class="nf-stretch__panel" id="nf-stretch-panel" aria-labelledby="nf-stretch-title" hidden>
                            <h2 class="nf-stretch__title" id="nf-stretch-title" tabindex="-1">Neck stretch</h2>

                            <div class="nf-stretch__stage">
                                @include('errors.partials.not-found-stretch-figure')

                                <div class="nf-ring" aria-hidden="true">
                                    <svg class="nf-ring__svg" viewBox="0 0 120 120">
                                        <circle class="nf-ring__track" cx="60" cy="60" r="52" />
                                        <circle class="nf-ring__progress" cx="60" cy="60" r="52" data-nf-ring />
                                    </svg>
                                    <span class="nf-ring__count">
                                        <span class="nf-ring__number" data-nf-count>{{ $notFound->stretchSeconds }}</span>
                                        <span class="nf-ring__unit">seconds</span>
                                    </span>
                                </div>
                            </div>

                            <ol class="nf-steps">
                                @foreach ($stretchSteps as $step)
                                    <li class="nf-steps__item" data-nf-step="{{ $step['key'] }}">
                                        <span class="nf-steps__name">{{ $step['name'] }}</span>
                                        <span class="nf-steps__text">{{ $step['text'] }}</span>
                                    </li>
                                @endforeach
                            </ol>

                            <p class="nf-stretch__done" data-nf-done hidden>All done. Your neck thanks you.</p>

                            <div class="nf-stretch__actions">
                                <button type="button" class="nf-btn nf-btn--outline nf-btn--small" data-nf-stop>Stop</button>
                                <button type="button" class="nf-btn nf-btn--outline nf-btn--small" data-nf-restart hidden>Start again</button>
                            </div>
                        </section>
                    </div>
                </div>

                <p class="nf-visually-hidden" aria-live="polite" data-nf-live></p>
            </div>
        </main>
    </body>
</html>
