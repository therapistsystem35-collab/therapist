declare global {
    interface Window {
        Survey?: {
            Model: new (schema: Record<string, unknown>) => SurveyModel;
            settings?: Record<string, unknown>;
        };
        theralinkEnsureSurveyJsAssets?: () => Promise<void>;
    }
}

export type SurveyModel = {
    data: Record<string, unknown>;
    mode: string;
    showCompletedPage: boolean;
    showNavigationButtons: boolean;
    onValueChanged: { add: (handler: () => void) => void };
    render: (host: HTMLElement) => void;
    getAllValues: () => Record<string, unknown>;
    dispose?: () => void;
};

let loading: Promise<void> | null = null;

function injectStylesheet(href: string): void {
    if (document.querySelector(`link[data-theralink-surveyjs][href="${href}"]`)) {
        return;
    }

    const link = document.createElement('link');
    link.rel = 'stylesheet';
    link.href = href;
    link.setAttribute('data-theralink-surveyjs', '1');
    document.head.appendChild(link);
}

function injectScript(src: string): Promise<void> {
    return new Promise((resolve, reject) => {
        const existing =
            document.querySelector(`script[data-theralink-surveyjs][src="${src}"]`) ||
            document.querySelector(`script[src="${src}"]`);

        if (existing) {
            if (existing.getAttribute('data-theralink-surveyjs-loaded') === '1') {
                resolve();
                return;
            }

            existing.addEventListener('load', () => resolve(), { once: true });
            existing.addEventListener(
                'error',
                () => reject(new Error('Failed to load SurveyJS script')),
                { once: true },
            );
            return;
        }

        const script = document.createElement('script');
        script.src = src;
        script.async = false;
        script.setAttribute('data-theralink-surveyjs', '1');
        script.addEventListener(
            'load',
            () => {
                script.setAttribute('data-theralink-surveyjs-loaded', '1');
                resolve();
            },
            { once: true },
        );
        script.addEventListener(
            'error',
            () => reject(new Error(`Failed to load ${src}`)),
            { once: true },
        );
        document.head.appendChild(script);
    });
}

/**
 * Load the same self-hosted SurveyJS 3.0.2 assets Filament uses.
 */
export function ensureSurveyJs(): Promise<void> {
    if (window.Survey?.Model) {
        return Promise.resolve();
    }

    if (typeof window.theralinkEnsureSurveyJsAssets === 'function') {
        return window.theralinkEnsureSurveyJsAssets();
    }

    if (loading) {
        return loading;
    }

    const coreCss = '/js/vendor/survey-js/3.0.2/survey-core.min.css';
    const physioCss = '/css/filament/Physio/Pages/surveyjs-physio.css';
    const coreJs = '/js/vendor/survey-js/3.0.2/survey.core.min.js';
    const uiJs = '/js/vendor/survey-js/3.0.2/survey-js-ui.min.js';

    loading = (async () => {
        injectStylesheet(coreCss);
        injectStylesheet(physioCss);
        await injectScript(coreJs);
        await injectScript(uiJs);

        if (!window.Survey?.Model) {
            throw new Error('SurveyJS core did not initialize');
        }
    })().catch((error) => {
        loading = null;
        throw error;
    });

    return loading;
}
