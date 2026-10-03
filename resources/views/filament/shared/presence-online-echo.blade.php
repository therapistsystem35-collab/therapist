{{-- Join presence-online on Admin / Physio / Patient panels (Echo already booted by Filament). --}}
@auth
    @php
        $presenceDebug = (bool) config('app.debug');
        $presenceJsPath = public_path('js/filament/presence-online.js');
        $presenceJsVer = is_file($presenceJsPath) ? (string) filemtime($presenceJsPath) : (string) time();
    @endphp
    <div
        id="tl-presence-online-boot"
        hidden
        data-debug="{{ $presenceDebug ? '1' : '0' }}"
    ></div>
    <script src="{{ asset('js/filament/presence-online.js') }}?v={{ $presenceJsVer }}"></script>
@endauth
