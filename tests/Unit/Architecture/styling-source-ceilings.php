<?php

declare(strict_types=1);

/*
| Ceilings for the styling source guard (StylingSourceGuardTest). Generated 2026-11-28 from HEAD ac43b6520.
|
| files: per css file under resources/js/spa and resources/js/documents (public site sheets excluded).
|   styling_rules = rule blocks that are not allowed by type (font-face, keyframes, @theme, custom-property-only,
|                   third party internals, html/body class toggles); hex = hex/rgb()/hsl() literals in their values;
|   apply = @apply uses.
| css_imports: lines importing a .css file, per ts/tsx file under resources/js.
| static_inline_styles: `style={{ ... }}` with literal values only, per tsx file under resources/js/spa.
|
| Lower a number in the same change that lowers the count; never raise it. A file that reaches 0 styling_rules and is
| not a token/allowed file is deleted together with its entry.
*/

return [
    'files' => [
        'resources/js/documents/critical/css-gate.css' => [
            'styling_rules' => 14,
            'hex' => 1,
            'apply' => 0,
        ],
        'resources/js/documents/critical/physio-theme.css' => [
            'styling_rules' => 6,
            'hex' => 3,
            'apply' => 0,
        ],
        'resources/js/spa/components/common/canvas/calendar/fullcalendar.css' => [
            'styling_rules' => 7,
            'hex' => 0,
            'apply' => 0,
        ],
        'resources/js/spa/components/common/canvas/pain-map/painMap.css' => [
            'styling_rules' => 16,
            'hex' => 0,
            'apply' => 0,
        ],
        'resources/js/spa/components/common/canvas/survey/survey-font.css' => [
            'styling_rules' => 0,
            'hex' => 0,
            'apply' => 0,
        ],
        'resources/js/spa/components/common/canvas/survey/surveyjs-physio.css' => [
            'styling_rules' => 3,
            'hex' => 0,
            'apply' => 0,
        ],
        'resources/js/spa/components/common/loading/page-loader.css' => [
            'styling_rules' => 15,
            'hex' => 0,
            'apply' => 0,
        ],
        'resources/js/spa/pages/auth/login.css' => [
            'styling_rules' => 0,
            'hex' => 0,
            'apply' => 0,
        ],
        'resources/js/spa/styles/admin.css' => [
            'styling_rules' => 25,
            'hex' => 0,
            'apply' => 0,
        ],
        'resources/js/spa/styles/app.css' => [
            'styling_rules' => 9,
            'hex' => 0,
            'apply' => 0,
        ],
        'resources/js/spa/styles/appointment-palette.css' => [
            'styling_rules' => 0,
            'hex' => 0,
            'apply' => 0,
        ],
        'resources/js/spa/styles/auth.css' => [
            'styling_rules' => 0,
            'hex' => 0,
            'apply' => 0,
        ],
        'resources/js/spa/styles/booking-public.css' => [
            'styling_rules' => 23,
            'hex' => 2,
            'apply' => 0,
        ],
        'resources/js/spa/styles/booking.css' => [
            'styling_rules' => 0,
            'hex' => 0,
            'apply' => 0,
        ],
        'resources/js/spa/styles/chart-palette.css' => [
            'styling_rules' => 1,
            'hex' => 0,
            'apply' => 0,
        ],
        'resources/js/spa/styles/dark-theme.css' => [
            'styling_rules' => 1,
            'hex' => 0,
            'apply' => 0,
        ],
        'resources/js/spa/styles/palette.css' => [
            'styling_rules' => 0,
            'hex' => 0,
            'apply' => 0,
        ],
        'resources/js/spa/styles/panel-theme.css' => [
            'styling_rules' => 5,
            'hex' => 0,
            'apply' => 0,
        ],
        'resources/js/spa/styles/patient-shell.css' => [
            'styling_rules' => 35,
            'hex' => 2,
            'apply' => 0,
        ],
        'resources/js/spa/styles/patient-tokens.css' => [
            'styling_rules' => 0,
            'hex' => 0,
            'apply' => 0,
        ],
        'resources/js/spa/styles/patient.css' => [
            'styling_rules' => 0,
            'hex' => 0,
            'apply' => 0,
        ],
        'resources/js/spa/styles/patient/book-appointment.css' => [
            'styling_rules' => 9,
            'hex' => 5,
            'apply' => 0,
        ],
        'resources/js/spa/styles/patient/case-detail.css' => [
            'styling_rules' => 62,
            'hex' => 14,
            'apply' => 0,
        ],
        'resources/js/spa/styles/patient/home.css' => [
            'styling_rules' => 62,
            'hex' => 79,
            'apply' => 0,
        ],
        'resources/js/spa/styles/patient/notifications.css' => [
            'styling_rules' => 36,
            'hex' => 24,
            'apply' => 0,
        ],
        'resources/js/spa/styles/patient/profile.css' => [
            'styling_rules' => 100,
            'hex' => 106,
            'apply' => 0,
        ],
        'resources/js/spa/styles/patient/therapist-detail.css' => [
            'styling_rules' => 2,
            'hex' => 1,
            'apply' => 0,
        ],
        'resources/js/spa/styles/physio.css' => [
            'styling_rules' => 0,
            'hex' => 0,
            'apply' => 0,
        ],
        'resources/js/spa/styles/print.css' => [
            'styling_rules' => 2,
            'hex' => 0,
            'apply' => 0,
        ],
        'resources/js/spa/styles/public.css' => [
            'styling_rules' => 0,
            'hex' => 0,
            'apply' => 0,
        ],
        'resources/js/spa/styles/reminders-skin.css' => [
            'styling_rules' => 0,
            'hex' => 0,
            'apply' => 0,
        ],
        'resources/js/spa/styles/settings-skin.css' => [
            'styling_rules' => 39,
            'hex' => 19,
            'apply' => 0,
        ],
        'resources/js/spa/styles/templates-skin.css' => [
            'styling_rules' => 2,
            'hex' => 2,
            'apply' => 0,
        ],
        'resources/js/spa/styles/tokens.css' => [
            'styling_rules' => 0,
            'hex' => 0,
            'apply' => 0,
        ],
    ],
    'css_imports' => [
        'resources/js/documents/boot.ts' => 3,
        'resources/js/print/PrintLayout.tsx' => 1,
        'resources/js/spa/components/common/canvas/calendar/Calendar.tsx' => 1,
        'resources/js/spa/components/common/canvas/pain-map/PainMapImage.tsx' => 1,
        'resources/js/spa/components/common/canvas/survey/SurveyForm.tsx' => 3,
        'resources/js/spa/components/common/loading/ContentLoader.tsx' => 1,
        'resources/js/spa/components/common/loading/CssGate.tsx' => 1,
        'resources/js/spa/pages/auth/AuthPages.tsx' => 1,
        'resources/js/spa/pages/auth/LoginPage.tsx' => 1,
    ],
    'static_inline_styles' => [
    ],
];
