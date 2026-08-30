<?php

declare(strict_types=1);

/**
 * Self-hosted vendor assets (same-origin — no SRI required).
 *
 * Paths are relative to /public. Version is pinned in the path so a future
 * bump gets a new directory rather than overwriting an immutable file.
 */
return [
    'chart_js' => 'js/vendor/chart.js/4.4.1/chart.umd.js',
    'survey_js_core' => 'js/vendor/survey-js/3.0.2/survey.core.min.js',
    'survey_js_ui' => 'js/vendor/survey-js/3.0.2/survey-js-ui.min.js',
    'survey_js_css' => 'js/vendor/survey-js/3.0.2/survey-core.min.css',
];
