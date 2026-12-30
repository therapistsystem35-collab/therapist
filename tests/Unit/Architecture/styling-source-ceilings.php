<?php

declare(strict_types=1);

/*
| Ceilings for the styling source guard (StylingSourceGuardTest). Generated 2026-11-28 from HEAD ac43b6520; regenerated 2026-12-20 for the from-play staging deploy.
|
| files: per css file under resources/js/spa and resources/js/documents (public site sheets excluded).
|   styling_rules = rule blocks that are not allowed by type (font-face, keyframes, @theme, custom-property-only,
|                   third party internals, html/body class toggles); hex = hex/rgb()/hsl() literals in their values;
|   apply = @apply uses.
| css_imports: lines importing a .css file, per ts/tsx file under resources/js.
| static_inline_styles: `style={{ ... }}` with literal values only, per tsx file under resources/js/spa.
|
| surveyjs-physio.css stays CSS on purpose: PHP prints its `.tpl-survey-section*` classes (SurveyJsTemplateMapper.php:479), so its
| rules are allowed by type and its ceiling is 0.
|
| Lower a number in the same change that lowers the count; never raise it. A file that reaches 0 styling_rules and is
| not a token/allowed file is deleted together with its entry.
*/

return [
    'files' => [
        'resources/js/documents/critical/css-gate.css' => [
            'styling_rules' => 13,
            'hex' => 1,
            'apply' => 0,
        ],
        'resources/js/documents/critical/physio-theme.css' => [
            'styling_rules' => 6,
            'hex' => 0,
            'apply' => 0,
        ],
        'resources/js/spa/components/common/canvas/calendar/appointments-calendar.css' => [
            'styling_rules' => 22,
            'hex' => 1,
            'apply' => 0,
        ],
        'resources/js/spa/components/common/canvas/calendar/fullcalendar.classic.css' => [
            'styling_rules' => 35,
            'hex' => 17,
            'apply' => 0,
        ],
        'resources/js/spa/components/common/canvas/calendar/fullcalendar.shadcn.css' => [
            'styling_rules' => 6,
            'hex' => 1,
            'apply' => 0,
        ],
        'resources/js/spa/components/common/canvas/survey/survey-font.css' => [
            'styling_rules' => 0,
            'hex' => 0,
            'apply' => 0,
        ],
        'resources/js/spa/components/common/canvas/survey/surveyjs-physio.css' => [
            'styling_rules' => 2,
            'hex' => 0,
            'apply' => 0,
        ],
        'resources/js/spa/pages/admin/leads/leads.css' => [
            'styling_rules' => 255,
            'hex' => 36,
            'apply' => 0,
        ],
        'resources/js/spa/pages/admin/whatsapp-messages/whatsapp-messages.css' => [
            'styling_rules' => 197,
            'hex' => 8,
            'apply' => 0,
        ],
        'resources/js/spa/pages/auth/login.css' => [
            'styling_rules' => 16,
            'hex' => 4,
            'apply' => 0,
        ],
        'resources/js/spa/styles/admin.css' => [
            'styling_rules' => 0,
            'hex' => 0,
            'apply' => 0,
        ],
        'resources/js/spa/styles/app.css' => [
            'styling_rules' => 15,
            'hex' => 4,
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
            'styling_rules' => 28,
            'hex' => 0,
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
            'styling_rules' => 0,
            'hex' => 0,
            'apply' => 0,
        ],
        'resources/js/spa/styles/patient-shell.css' => [
            'styling_rules' => 1,
            'hex' => 0,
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
        'resources/js/spa/styles/patient/case-detail.css' => [
            'styling_rules' => 0,
            'hex' => 0,
            'apply' => 0,
        ],
        'resources/js/spa/styles/patient/mobile.css' => [
            'styling_rules' => 238,
            'hex' => 21,
            'apply' => 0,
        ],
        'resources/js/spa/styles/patient/profile.css' => [
            'styling_rules' => 51,
            'hex' => 3,
            'apply' => 0,
        ],
        'resources/js/spa/styles/patient/therapist-detail.css' => [
            'styling_rules' => 0,
            'hex' => 0,
            'apply' => 0,
        ],
        'resources/js/spa/styles/physio.css' => [
            'styling_rules' => 4,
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
        'resources/js/spa/styles/tokens.css' => [
            'styling_rules' => 0,
            'hex' => 0,
            'apply' => 0,
        ],
    ],
    'css_imports' => [
        'resources/js/documents/boot.ts' => 3,
        'resources/js/print/PrintLayout.tsx' => 1,
        'resources/js/spa/components/common/canvas/calendar/CalendarClassic.tsx' => 5,
        'resources/js/spa/components/common/canvas/calendar/CalendarShadcn.tsx' => 5,
        // React Flow's base stylesheet (positioning, handles, edges): a third-party canvas, like FullCalendar and SurveyJS.
        'resources/js/spa/components/common/canvas/icf/IcfFlow.tsx' => 1,
        'resources/js/spa/components/common/canvas/survey/SurveyForm.tsx' => 3,
        'resources/js/spa/pages/admin/Leads.tsx' => 1,
        'resources/js/spa/pages/admin/WhatsAppMessages.tsx' => 1,
        'resources/js/spa/pages/auth/AuthPages.tsx' => 1,
        'resources/js/spa/pages/auth/LoginPage.tsx' => 1,
    ],
    'static_inline_styles' => [
    ],
];
