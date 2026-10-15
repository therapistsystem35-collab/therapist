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
     * wire:navigate re-inserts one-time inline scripts. Chrome logs those copies.
     * Keep the first copy, and give any script that must run its nonce before text.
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

            const incoming = html.match(/\bnonce=(['"])([^'"]+)\1/i);
            if (incoming && incoming[2] && incoming[2] !== nonce) {
                html = html.split(incoming[2]).join(nonce);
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
            if (! (node instanceof HTMLScriptElement) || node.textContent) {
                return;
            }
            const nonce = documentNonce();
            if (! nonce) {
                return;
            }
            node.nonce = nonce;
        };

        const mintedScripts = new WeakSet();
        const originalCreateElement = document.createElement;
        document.createElement = function (name, options) {
            const el = originalCreateElement.call(this, name, options);
            if (String(name).toLowerCase() === 'script') {
                const nonce = documentNonce();
                if (nonce) {
                    el.nonce = nonce;
                }
                mintedScripts.add(el);
            }

            return el;
        };

        const remintInlineScript = (node) => {
            if (! (node instanceof HTMLScriptElement) || node.src || mintedScripts.has(node) || document.documentElement.contains(node)) {
                return node;
            }
            const nonce = documentNonce();
            if (! nonce) {
                return node;
            }

            const fresh = originalCreateElement.call(document, 'script');
            fresh.nonce = nonce;
            mintedScripts.add(fresh);
            fresh.async = node.async;

            for (const attr of node.attributes) {
                if (attr.name.toLowerCase() === 'nonce') {
                    continue;
                }
                fresh.setAttribute(attr.name, attr.value);
            }

            fresh.textContent = node.textContent ?? '';

            return fresh;
        };

        const seenOnce = new Set();
        const normalizeOnce = (text) => (text || '')
            .replace(/nonce:\s*['"][^'"]*['"]/g, 'nonce:""')
            .replace(/\s+/g, ' ')
            .trim();
        const rememberOnceScripts = () => {
            document.querySelectorAll('script[data-navigate-once]:not([src])').forEach((script) => {
                if (! script.textContent || script.type === 'application/json') {
                    return;
                }
                seenOnce.add(normalizeOnce(script.textContent));
            });
        };
        const isDuplicateOnce = (script) => script instanceof HTMLScriptElement
            && ! script.src
            && script.hasAttribute('data-navigate-once')
            && seenOnce.has(normalizeOnce(script.textContent));
        const disarm = (script) => {
            script.type = 'application/json';
            script.textContent = '';
        };

        const originalReplaceWith = Element.prototype.replaceWith;
        const prepareTree = (node) => {
            if (! node) {
                return;
            }
            const scripts = node instanceof HTMLScriptElement
                ? [node]
                : (typeof node.querySelectorAll === 'function' ? [...node.querySelectorAll('script')] : []);

            scripts.forEach((script) => {
                if (script.src) {
                    applyScriptNonce(script);
                    return;
                }
                if (isDuplicateOnce(script)) {
                    disarm(script);
                    return;
                }
                const fresh = remintInlineScript(script);
                if (fresh !== script && script.parentNode) {
                    originalReplaceWith.call(script, fresh);
                }
            });
        };

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', rememberOnceScripts);
        } else {
            rememberOnceScripts();
        }
        document.addEventListener('livewire:navigate', rememberOnceScripts);
        document.addEventListener('livewire:navigated', rememberOnceScripts);

        const outerHtml = Object.getOwnPropertyDescriptor(Element.prototype, 'outerHTML');
        if (outerHtml?.get) {
            const outerHtmlDefinition = {
                configurable: true,
                enumerable: outerHtml.enumerable,
                get() {
                    return outerHtml.get.call(this).replace(/\snonce=(['"])[^'"]*\1/gi, '');
                },
            };
            if (outerHtml.set) {
                outerHtmlDefinition.set = outerHtml.set;
            }
            Object.defineProperty(Element.prototype, 'outerHTML', outerHtmlDefinition);
        }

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
                if (! this.textContent) {
                    this.nonce = documentNonce() || String(value ?? '');
                }

                return;
            }

            originalSetAttribute.call(this, name, value);
        };

        Element.prototype.replaceWith = function (...nodes) {
            rememberOnceScripts();
            nodes.forEach((node) => prepareTree(node));

            return originalReplaceWith.apply(this, nodes);
        };

        const wrapInsert = (proto, method) => {
            const original = proto[method];
            proto[method] = function (node, referenceNode) {
                rememberOnceScripts();
                if (node instanceof HTMLScriptElement && isDuplicateOnce(node)) {
                    return node;
                }
                prepareTree(node);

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
