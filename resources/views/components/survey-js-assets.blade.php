@php
    $lazy = (bool) ($lazy ?? false);
    $includeDesigner = $includeDesigner ?? false;

    $surveyCssPath = config('vendor-assets.survey_js_css');
    $surveyCorePath = config('vendor-assets.survey_js_core');
    $surveyUiPath = config('vendor-assets.survey_js_ui');
    $surveyPhysioCssPath = 'css/filament/Physio/Pages/surveyjs-physio.css';
    $surveyBuilderJsPath = public_path('js/filament/physio/template-survey-preview.js');

    $surveyCssUrl = asset($surveyCssPath).'?v='.filemtime(public_path($surveyCssPath));
    $surveyPhysioCssUrl = asset($surveyPhysioCssPath).'?v='.filemtime(public_path($surveyPhysioCssPath));
    $surveyCoreUrl = asset($surveyCorePath).'?v='.filemtime(public_path($surveyCorePath));
    $surveyUiUrl = asset($surveyUiPath).'?v='.filemtime(public_path($surveyUiPath));
    $surveyBuilderJsUrl = file_exists($surveyBuilderJsPath)
        ? asset('js/filament/physio/template-survey-preview.js').'?v='.filemtime($surveyBuilderJsPath)
        : null;
@endphp

@if ($lazy)
    {{-- Lazy: no first-paint cost. Call window.theralinkEnsureSurveyJsAssets() before designer/preview use. --}}
    <script nonce="{{ $cspNonce ?? '' }}" data-navigate-once>
    (() => {
        if (typeof window.theralinkEnsureSurveyJsAssets === 'function') {
            return;
        }

        const cssHrefs = @js([$surveyCssUrl, $surveyPhysioCssUrl]);
        const scriptSrcs = @js(array_values(array_filter([
            $surveyCoreUrl,
            $surveyUiUrl,
            $surveyBuilderJsUrl,
        ])));
        const nonce = @js($cspNonce ?? '');

        let pending = null;

        const injectStylesheet = (href) => {
            if (document.querySelector(`link[data-theralink-surveyjs][href="${href}"]`)) {
                return;
            }

            const link = document.createElement('link');
            link.rel = 'stylesheet';
            link.href = href;
            link.setAttribute('data-theralink-surveyjs', '1');
            document.head.appendChild(link);
        };

        const injectScript = (src) => new Promise((resolve, reject) => {
            const existing = document.querySelector(`script[data-theralink-surveyjs][src="${src}"]`)
                || document.querySelector(`script[src="${src}"]`);

            if (existing) {
                if (existing.dataset.theralinkSurveyjsLoaded === '1' || existing.getAttribute('data-theralink-surveyjs-loaded') === '1') {
                    resolve();

                    return;
                }

                existing.addEventListener('load', () => resolve(), { once: true });
                existing.addEventListener('error', () => reject(new Error('Failed to load SurveyJS script')), { once: true });

                return;
            }

            const script = document.createElement('script');
            script.src = src;
            script.async = false;
            script.setAttribute('data-theralink-surveyjs', '1');
            script.setAttribute('data-navigate-once', '');

            if (nonce) {
                script.nonce = nonce;
            }

            script.addEventListener('load', () => {
                script.setAttribute('data-theralink-surveyjs-loaded', '1');
                resolve();
            }, { once: true });
            script.addEventListener('error', () => reject(new Error(`Failed to load ${src}`)), { once: true });
            document.head.appendChild(script);
        });

        window.theralinkEnsureSurveyJsAssets = () => {
            if (window.Survey && window.TheraLinkTemplateSurvey) {
                window.TheraLinkTemplateSurvey.boot?.();

                return Promise.resolve();
            }

            if (pending) {
                return pending;
            }

            pending = (async () => {
                cssHrefs.forEach(injectStylesheet);

                for (const src of scriptSrcs) {
                    await injectScript(src);
                }

                if (! window.Survey) {
                    throw new Error('SurveyJS core did not initialize');
                }

                window.TheraLinkTemplateSurvey?.boot?.();
            })().catch((error) => {
                pending = null;
                throw error;
            });

            return pending;
        };
    })();
    </script>
@else
    <link href="{{ $surveyCssUrl }}" rel="stylesheet" data-tl-css-defer>
    <link href="{{ $surveyPhysioCssUrl }}" rel="stylesheet" data-tl-css-defer>

    <script src="{{ $surveyCoreUrl }}" nonce="{{ $cspNonce ?? '' }}" defer></script>
    <script src="{{ $surveyUiUrl }}" nonce="{{ $cspNonce ?? '' }}" defer></script>
    @if ($surveyBuilderJsUrl)
        <script src="{{ $surveyBuilderJsUrl }}" nonce="{{ $cspNonce ?? '' }}" defer></script>
    @else
        @vite(['resources/js/filament/physio/template-survey-preview.js'])
    @endif
@endif
