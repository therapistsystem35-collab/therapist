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

    /**
     * wire:navigate CSP: the document keeps the first-paint nonce, but every
     * Livewire fetch ships HTML stamped with a new nonce. Rewrite fetched HTML
     * + force script.nonce to the document nonce so inline scripts don't report.
     */
    if (! window.__theralinkCspNavigateBridgeReady) {
        window.__theralinkCspNavigateBridgeReady = true;

        const documentNonce = () => (
            window.__theralinkCsp?.nonce
            || document.querySelector('meta#theralink-csp-nonce')?.content
            || ''
        );

        const rewriteHtmlNonces = (html) => {
            const nonce = documentNonce();
            if (! nonce || typeof html !== 'string') {
                return html;
            }

            return html
                .replace(/\snonce=(['"])[^'"]*\1/gi, ` nonce="${nonce}"`)
                .replace(
                    /(<meta\b[^>]*\bid=["']theralink-csp-nonce["'][^>]*\bcontent=)(['"])[^'"]*\2/gi,
                    `$1$2${nonce}$2`,
                )
                .replace(
                    /(<meta\b[^>]*\bname=["']csp-nonce["'][^>]*\bcontent=)(['"])[^'"]*\2/gi,
                    `$1$2${nonce}$2`,
                );
        };

        const applyScriptNonce = (node) => {
            if (! (node instanceof HTMLScriptElement)) {
                return;
            }
            const nonce = documentNonce();
            if (! nonce) {
                return;
            }
            node.setAttribute('nonce', nonce);
            node.nonce = nonce;
        };

        const originalParseFromString = DOMParser.prototype.parseFromString;
        DOMParser.prototype.parseFromString = function (string, type) {
            if (type === 'text/html') {
                string = rewriteHtmlNonces(string);
            }

            return originalParseFromString.call(this, string, type);
        };

        const originalSetAttribute = Element.prototype.setAttribute;
        Element.prototype.setAttribute = function (name, value) {
            if (String(name).toLowerCase() === 'nonce' && this instanceof HTMLScriptElement) {
                const nonce = documentNonce() || String(value ?? '');
                originalSetAttribute.call(this, name, nonce);
                this.nonce = nonce;

                return;
            }

            originalSetAttribute.call(this, name, value);
        };

        const wrapInsert = (proto, method) => {
            const original = proto[method];
            proto[method] = function (node, referenceNode) {
                if (node instanceof HTMLScriptElement) {
                    applyScriptNonce(node);
                } else if (node instanceof DocumentFragment) {
                    node.querySelectorAll?.('script')?.forEach(applyScriptNonce);
                }

                return method === 'insertBefore'
                    ? original.call(this, node, referenceNode)
                    : original.call(this, node);
            };
        };

        wrapInsert(Node.prototype, 'appendChild');
        wrapInsert(Node.prototype, 'insertBefore');
    }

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
