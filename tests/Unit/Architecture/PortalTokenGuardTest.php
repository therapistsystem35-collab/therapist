<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Portal token guard (F4)
|--------------------------------------------------------------------------
|
| Source: .cursor/rules/theralink.mdc (SPA UI rules); from the shadcn migration plan (rules in 2.7, guards in Progress), deleted when done (git history).
| Originally 7-real-react-ui-plan.md (section 3.2), retired in 56bc5111 (see git history).
|
| No hex, rgb(), or hsl() color in resources/js/spa tsx files or in
| component CSS, and no --primary (or old --color-primary) declaration outside the token file
| and the portal stylesheets. Every count must be 0. Since S3 of the React-only
| frontend plan, resources/js/{site,mail,print} are checked too.
|
*/

// Production parity copies, to be removed when the pages move to the kit.
const PORTAL_TOKEN_PARITY_EXEMPT_FILES = [
    // patient parity
    'resources/js/spa/components/common/NotificationRow.tsx',
    'resources/js/spa/components/common/ToolbarIconButton.tsx',
    'resources/js/spa/pages/shared/NotificationsPage.tsx',
    'resources/js/spa/styles/patient-tokens.css',
    // physio parity
    'resources/js/spa/components/common/InfoTip.tsx',
    'resources/js/spa/components/common/SectionNav.tsx',
    'resources/js/spa/components/common/booking-settings/BookingControls.tsx',
    'resources/js/spa/components/common/booking-settings/BookingHours.tsx',
    'resources/js/spa/components/common/booking-settings/BookingSaveBar.tsx',
    'resources/js/spa/components/common/booking-settings/BookingStatus.tsx',
    'resources/js/spa/components/common/booking-settings/BookingTimeOff.tsx',
    'resources/js/spa/components/common/location/LocationCard.tsx',
    'resources/js/spa/pages/physio/Settings.tsx',
    'resources/js/spa/pages/physio/settings/CategoriesTab.tsx',
    'resources/js/spa/pages/physio/settings/PracticeTab.tsx',
    'resources/js/spa/pages/physio/settings/RemindersPreview.tsx',
    'resources/js/spa/pages/physio/settings/SecurityTab.tsx',
    // baseline 2026-12-20 (from-play staging), to move to tokens
    'resources/js/spa/pages/physio/AppointmentsPage.tsx',
    'resources/js/site/marketing/home/HomeHero.tsx',
];

function portalTokenIsParityExempt(string $path): bool
{
    $normalized = str_replace('\\', '/', $path);

    foreach (PORTAL_TOKEN_PARITY_EXEMPT_FILES as $exempt) {
        if (str_ends_with($normalized, '/'.$exempt)) {
            return true;
        }
    }

    return false;
}

/**
 * Domain canvases (FullCalendar, SurveyJS, pain map) keep their library colors.
 *
 * @return list<string>
 */
function portalTokenCanvasCssBasenames(): array
{
    return [
        'fullcalendar.css',
        'fullcalendar.classic.css',
        'fullcalendar.shadcn.css',
        'appointments-calendar.css',
        'surveyjs-physio.css',
    ];
}

/**
 * React-only frontend plan S3.3: the site, mail and print templates read tokens too
 * (mail inlines resources/js/generated/tokens.json, which is outside these folders).
 *
 * @return list<string>
 */
function portalTokenSiteMailPrintFiles(): array
{
    $files = [];

    foreach (['site', 'mail', 'print'] as $area) {
        $directory = dirname(__DIR__, 3).'/resources/js/'.$area;
        if (! is_dir($directory)) {
            continue;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $file) {
            if ($file->isFile() && in_array($file->getExtension(), ['tsx', 'ts', 'css'], true) && ! portalTokenIsParityExempt($file->getPathname())) {
                $files[] = $file->getPathname();
            }
        }
    }

    return $files;
}

/**
 * @return list<string>
 */
function portalTokenColorFiles(): array
{
    $root = dirname(__DIR__, 3);
    $files = [];
    $canvas = portalTokenCanvasCssBasenames();

    $spa = $root.'/resources/js/spa';
    if (is_dir($spa)) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($spa, FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'tsx' && ! portalTokenIsParityExempt($file->getPathname())) {
                $files[] = $file->getPathname();
            }
        }
    }

    $components = $root.'/resources/js/spa/components';
    if (is_dir($components)) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($components, FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'css') {
                continue;
            }
            if (in_array($file->getBasename(), $canvas, true)) {
                continue;
            }
            $files[] = $file->getPathname();
        }
    }

    $files = [...$files, ...portalTokenSiteMailPrintFiles()];

    sort($files);

    return $files;
}

function portalTokenIsAllowedPrimaryFile(string $path): bool
{
    $normalized = str_replace('\\', '/', $path);

    foreach ([
        'resources/js/spa/styles/tokens.css',
        'resources/js/spa/styles/admin.css',
        'resources/js/spa/styles/physio.css',
        // The Colored / White / Dark shell surfaces Physio and Admin share.
        'resources/js/spa/styles/panel-theme.css',
        'resources/js/spa/styles/patient.css',
        'resources/js/spa/styles/auth.css',
        'resources/js/spa/styles/booking.css',
        'resources/js/spa/styles/public.css',
        // The site has no dark theme, so site.css has no dark block (see its header).
        'resources/js/spa/styles/site.css',
    ] as $allowed) {
        if (str_ends_with($normalized, $allowed)) {
            return true;
        }
    }

    return false;
}

/**
 * @return list<string>
 */
function portalTokenPrimaryFiles(): array
{
    $directory = dirname(__DIR__, 3).'/resources/js/spa';
    if (! is_dir($directory)) {
        return [];
    }

    $files = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
    );

    foreach ($iterator as $file) {
        if (! $file->isFile()) {
            continue;
        }

        if (! in_array($file->getExtension(), ['tsx', 'ts', 'jsx', 'js', 'css'], true)) {
            continue;
        }

        if (portalTokenIsAllowedPrimaryFile($file->getPathname()) || portalTokenIsParityExempt($file->getPathname())) {
            continue;
        }

        if (in_array($file->getBasename(), portalTokenCanvasCssBasenames(), true)) {
            continue;
        }

        $files[] = $file->getPathname();
    }

    $files = [...$files, ...portalTokenSiteMailPrintFiles()];

    sort($files);

    return $files;
}

/**
 * @return array{hex: int, functional: int, primary: int}
 */
function portalTokenCounts(): array
{
    $hex = 0;
    $functional = 0;

    foreach (portalTokenColorFiles() as $file) {
        $source = (string) file_get_contents($file);
        $hexFound = preg_match_all('/#(?:[0-9A-Fa-f]{8}|[0-9A-Fa-f]{6}|[0-9A-Fa-f]{4}|[0-9A-Fa-f]{3})\b/', $source);
        $rgbFound = preg_match_all('/\brgba?\(/', $source);
        $hslFound = preg_match_all('/\bhsla?\(/', $source);
        $hex += $hexFound === false ? 0 : $hexFound;
        $functional += ($rgbFound === false ? 0 : $rgbFound) + ($hslFound === false ? 0 : $hslFound);
    }

    $primary = 0;
    foreach (portalTokenPrimaryFiles() as $file) {
        $found = preg_match_all('/(?<![\w-])--(?:color-)?primary[\'"]?\s*:/', (string) file_get_contents($file));
        $primary += $found === false ? 0 : $found;
    }

    return [
        'hex' => $hex,
        'functional' => $functional,
        'primary' => $primary,
    ];
}

test('portals use tokens: no color literals and no stray primary declarations', function (): void {
    expect(portalTokenCounts())->toBe(['hex' => 0, 'functional' => 0, 'primary' => 0]);
});

/**
 * @return list<string>
 */
function portalTokenSidebarNames(): array
{
    return [
        '--sidebar',
        '--sidebar-foreground',
        '--sidebar-border',
        '--sidebar-primary',
        '--sidebar-primary-foreground',
        '--sidebar-accent',
        '--sidebar-accent-foreground',
        '--sidebar-ring',
    ];
}

/**
 * Token blocks (a dark-theme selector whose body declares custom properties) that miss a sidebar token.
 *
 * @return list<string> "file: selector: --token"
 */
function portalTokenDarkSidebarGaps(): array
{
    $styles = dirname(__DIR__, 3).'/resources/js/spa/styles';
    $gaps = [];

    foreach (glob($styles.'/*.css') ?: [] as $file) {
        preg_match_all('/([^{}]*data-theme="dark"[^{}]*)\{([^{}]*)\}/', (string) file_get_contents($file), $blocks, PREG_SET_ORDER);

        foreach ($blocks as [, $selector, $body]) {
            // A portal's own dark block only sets its accent; dark-theme.css defines the surfaces.
            if (preg_match('/^\s*--(?:background|sidebar)\s*:/m', $body) !== 1) {
                continue;
            }

            foreach (portalTokenSidebarNames() as $token) {
                if (preg_match('/(?<![\w-])'.preg_quote($token, '/').'\s*:/', $body) !== 1) {
                    $gaps[] = basename($file).': '.trim($selector).': '.$token;
                }
            }
        }
    }

    sort($gaps);

    return $gaps;
}

test('every dark token block defines every sidebar token', function (): void {
    expect(portalTokenDarkSidebarGaps())->toBe([]);
});
