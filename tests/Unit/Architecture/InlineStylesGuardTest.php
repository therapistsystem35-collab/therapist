<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Inline Styles Architecture Guard (Phase 7)
|--------------------------------------------------------------------------
|
| TheraLink Design Rule (.cursor/rules/filament-design.mdc):
| "❌ Forbidden: Inline style=\"\" attributes"
| "✅ Stack: Tailwind CSS utility classes + scoped CSS in public/css/filament/ + CSS variables"
|
| Source: docs/[01] Checkpoints/inline-styles/[01] phased-inline-styles-cleanup-plan.md
|
| Enforces:
| 1. Scans `resources/views/` recursively for raw HTML `style=""` attributes.
| 2. Ignores exempt paths where inline CSS is strictly mandated by engines:
|    - `exports/` (DomPDF cannot parse Tailwind v4 / modern CSS; requires static styles)
|    - `mail/` (Transactional HTML emails strip external stylesheets in Gmail/Outlook)
|    - `appointments/*-print.blade.php` (DomPDF schedule print views)
|    - `pdf-header.blade.php` (Shared DomPDF branding header partial)
| 3. Permits allowed dynamic runtime styling:
|    - `x-cloak` fallback (`display:\s*none`)
|    - Dynamic runtime interpolations: `width:\s*\{\{`, `height:\s*\{\{`, `background:\s*\{\{`
|    - Pure CSS variable declarations (`--[var-name]: ...`)
| 4. Fails if new raw inline styling (e.g., hardcoded colors, borders, margins) is introduced into core application views.
|
*/

/**
 * Check if a relative view path is an engine-exempt view (DomPDF or HTML email).
 */
function isExemptInlineStylePath(string $relativePath): bool
{
    $exemptRegexes = [
        '#^exports/#',
        '#^mail/#',
        '#appointments/.*-print\.blade\.php$#',
        '#pdf-header\.blade\.php$#',
    ];

    foreach ($exemptRegexes as $regex) {
        if (preg_match($regex, $relativePath) === 1) {
            return true;
        }
    }

    return false;
}

/**
 * Check if an extracted HTML style attribute string is an allowed dynamic runtime style.
 */
function isAllowedDynamicInlineStyle(string $styleAttribute): bool
{
    $trimmed = trim($styleAttribute);

    if (! preg_match('/^style\s*=\s*["\']([\s\S]*)["\']$/i', $trimmed, $matches)) {
        return false;
    }

    $inner = trim($matches[1]);

    // 1. Alpine.js cloak / display none guard
    if (preg_match('/display:\s*none/i', $inner) === 1) {
        return true;
    }

    // 2. Dynamic runtime Blade interpolations (e.g. dynamic widths, heights, colors)
    if (preg_match('/^(width|(min-)?height|background):\s*\{\{/i', $inner) === 1) {
        return true;
    }

    // 3. CSS custom property variables only (e.g. --sidebar-width: 16rem; or --pm-left: {{ $x }}%;)
    if (preg_match('/^(--[a-zA-Z0-9_-]+:\s*[^;]+;?\s*)+$/i', $inner) === 1) {
        return true;
    }

    return false;
}

/**
 * Scan views directory and return any forbidden inline style occurrences.
 *
 * @return array<int, array{file: string, line: int, style: string}>
 */
function scanViewsForForbiddenInlineStyles(string $viewsPath): array
{
    $violations = [];
    $realViewsPath = realpath($viewsPath);

    if ($realViewsPath === false || ! is_dir($realViewsPath)) {
        return $violations;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($realViewsPath, FilesystemIterator::SKIP_DOTS),
    );

    foreach ($iterator as $fileInfo) {
        if (! $fileInfo->isFile() || $fileInfo->getExtension() !== 'php') {
            continue;
        }

        $fullPath = $fileInfo->getPathname();
        $relativePath = str_replace('\\', '/', substr($fullPath, strlen($realViewsPath) + 1));

        if (isExemptInlineStylePath($relativePath)) {
            continue;
        }

        $content = file_get_contents($fullPath);
        if ($content === false) {
            continue;
        }

        // Match HTML style="..." or style='...' attributes (excluding :style or x-bind:style)
        if (preg_match_all('/(?<![-:])\bstyle\s*=\s*("[^"]*"|\'[^\']*\')/is', $content, $matches, PREG_OFFSET_CAPTURE) === 0) {
            continue;
        }

        foreach ($matches[0] as $match) {
            $rawStyle = (string) $match[0];
            $offset = (int) $match[1];

            if (! isAllowedDynamicInlineStyle($rawStyle)) {
                $lineNumber = substr_count(substr($content, 0, $offset), "\n") + 1;
                $violations[] = [
                    'file' => $relativePath,
                    'line' => $lineNumber,
                    'style' => $rawStyle,
                ];
            }
        }
    }

    return $violations;
}

test('core application blade views do not contain forbidden raw inline styles', function (): void {
    $viewsPath = dirname(__DIR__, 3).'/resources/views';
    $violations = scanViewsForForbiddenInlineStyles($viewsPath);

    if (! empty($violations)) {
        $messages = array_map(
            fn (array $v): string => "  - {$v['file']}:{$v['line']} => {$v['style']}",
            $violations,
        );

        $this->fail(
            'Found '.count($violations)." forbidden inline style attribute(s) in core views:\n".
            implode("\n", $messages).
            "\n\nTheraLink design standards require Tailwind utility classes, CSS variables, or scoped CSS files."
        );
    }

    expect($violations)->toBeEmpty();
});

test('inline styles guard correctly identifies allowed dynamic patterns and rejects forbidden static styles', function (): void {
    // Allowed patterns
    expect(isAllowedDynamicInlineStyle('style="display: none;"'))->toBeTrue();
    expect(isAllowedDynamicInlineStyle('style="display:none"'))->toBeTrue();
    expect(isAllowedDynamicInlineStyle('style="width: {{ $percent }}%;"'))->toBeTrue();
    expect(isAllowedDynamicInlineStyle('style="width:{{ min(100, $usedPercent) }}%;"'))->toBeTrue();
    expect(isAllowedDynamicInlineStyle('style="height: {{ (int) $height }}px;"'))->toBeTrue();
    expect(isAllowedDynamicInlineStyle('style="min-height: {{ (int) $height }}px;"'))->toBeTrue();
    expect(isAllowedDynamicInlineStyle('style="background:{{ $item[\'color\'] }};"'))->toBeTrue();
    expect(isAllowedDynamicInlineStyle('style="--sidebar-width: 16rem; --sidebar-width-icon: 3rem;"'))->toBeTrue();
    expect(isAllowedDynamicInlineStyle('style="--pm-left: {{ (float) $x * 100 }}%; --pm-top: {{ (float) $y * 100 }}%;"'))->toBeTrue();

    // Forbidden static styling patterns
    expect(isAllowedDynamicInlineStyle('style="color: #ffffff;"'))->toBeFalse();
    expect(isAllowedDynamicInlineStyle('style="background: #111827;"'))->toBeFalse();
    expect(isAllowedDynamicInlineStyle('style="margin: 0 0 10px;"'))->toBeFalse();
    expect(isAllowedDynamicInlineStyle('style="border: 1px solid #e5e7eb;"'))->toBeFalse();
    expect(isAllowedDynamicInlineStyle('style="font-size: 14px; font-weight: bold;"'))->toBeFalse();
    expect(isAllowedDynamicInlineStyle('style="padding: 20px;"'))->toBeFalse();
    expect(isAllowedDynamicInlineStyle('style="width: 100px;"'))->toBeFalse();
    expect(isAllowedDynamicInlineStyle('style="display: flex; align-items: center;"'))->toBeFalse();
});

test('dompdf exports, transactional emails, and appointment print views are explicitly exempt', function (): void {
    // DomPDF reports
    expect(isExemptInlineStylePath('exports/patient-record.blade.php'))->toBeTrue();
    expect(isExemptInlineStylePath('exports/income-statement-report.blade.php'))->toBeTrue();
    expect(isExemptInlineStylePath('exports/case-report.blade.php'))->toBeTrue();
    expect(isExemptInlineStylePath('exports/patient-case-report.blade.php'))->toBeTrue();
    expect(isExemptInlineStylePath('exports/analytics-report.blade.php'))->toBeTrue();
    expect(isExemptInlineStylePath('exports/patient-session-report.blade.php'))->toBeTrue();
    expect(isExemptInlineStylePath('exports/therapist-export-case-report.blade.php'))->toBeTrue();

    // Shared DomPDF kit partials (covered by exports/ prefix)
    expect(isExemptInlineStylePath('exports/partials/logo.blade.php'))->toBeTrue();
    expect(isExemptInlineStylePath('exports/partials/base-styles.blade.php'))->toBeTrue();
    expect(isExemptInlineStylePath('exports/partials/document-header.blade.php'))->toBeTrue();
    expect(isExemptInlineStylePath('exports/partials/footer-confidential.blade.php'))->toBeTrue();
    expect(isExemptInlineStylePath('exports/partials/footer-confidential.blade.php'))->toBeTrue();
    expect(isExemptInlineStylePath('exports/partials/arabic-text.blade.php'))->toBeTrue();

    // DomPDF print schedules & headers
    expect(isExemptInlineStylePath('filament/physio/appointments/day-print.blade.php'))->toBeTrue();
    expect(isExemptInlineStylePath('filament/physio/appointments/week-print.blade.php'))->toBeTrue();
    expect(isExemptInlineStylePath('filament/physio/appointments/month-print.blade.php'))->toBeTrue();
    expect(isExemptInlineStylePath('filament/physio/appointments/partials/pdf-header.blade.php'))->toBeTrue();

    // Transactional email templates
    expect(isExemptInlineStylePath('mail/contact-form-received.blade.php'))->toBeTrue();
    expect(isExemptInlineStylePath('mail/patient-case-report.blade.php'))->toBeTrue();

    // Non-exempt core views
    expect(isExemptInlineStylePath('filament/admin/pages/storage.blade.php'))->toBeFalse();
    expect(isExemptInlineStylePath('filament/physio/patients/folders/medical-history.blade.php'))->toBeFalse();
    expect(isExemptInlineStylePath('filament/shared/pages/notifications.blade.php'))->toBeFalse();
    expect(isExemptInlineStylePath('public/contact.blade.php'))->toBeFalse();
});
