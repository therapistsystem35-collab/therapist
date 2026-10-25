@php
    use Illuminate\Support\Facades\Vite;

    $cspNonce = Vite::cspNonce() ?? Vite::useCspNonce();
    $rumJsPath = public_path('js/filament/web-vitals-rum.js');
    $rumJsVer = is_file($rumJsPath) ? (string) filemtime($rumJsPath) : (string) time();
    $enabled = (bool) config('theralink.rum.enabled', true);
    $sampleRate = (float) config('theralink.rum.sample_rate', 1.0);
@endphp

@if ($enabled)
    <script nonce="{{ $cspNonce }}" data-navigate-once>
        window.__theralinkRum = {
            enabled: true,
            endpoint: @js(url('/rum/web-vitals')),
            panel: @js(filament()->getId()),
            route: @js(request()->route()?->getName()),
            path: @js('/'.ltrim(request()->path(), '/')),
            sampleRate: @js($sampleRate),
        };
    </script>
    <script data-navigate-once src="{{ asset('js/filament/web-vitals-rum.js') }}?v={{ $rumJsVer }}"></script>
@endif
