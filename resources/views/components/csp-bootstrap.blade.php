@php
    use Illuminate\Support\Facades\Vite;

    $cspNonce = Vite::cspNonce() ?? Vite::useCspNonce();
@endphp

{{-- Exposes the per-request nonce + Chart.js self-hosted path for dynamic script loaders. --}}
<meta name="csp-nonce" content="{{ $cspNonce }}" id="theralink-csp-nonce">
<script nonce="{{ $cspNonce }}" data-navigate-once>
    window.__theralinkCsp = {
        nonce: @js($cspNonce),
        chartJs: @js(['url' => asset(config('vendor-assets.chart_js'))]),
    };

    if (! window.__theralinkSpaNavListenersReady) {
        window.__theralinkSpaNavListenersReady = true;

        window.addEventListener('page-changed', () => {
            const section = document.getElementById('therapists-table-section');

            if (section) {
                section.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        });
    }
</script>
