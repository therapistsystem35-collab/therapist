<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| UI debt guard (F1, F2, F5)
|--------------------------------------------------------------------------
|
| Source: .cursor/rules/theralink.mdc (SPA UI rules); from the shadcn migration plan (rules in 2.7, guards in Progress), deleted when done (git history).
| Originally 7-real-react-ui-plan.md, retired in 56bc5111 (see git history).
|
| The same counts as scripts/ui-debt.sh. Every count must be 0.
|
| css_lines          newlines under public/css/filament/ (wc -l)
| tm                 tm-* in resources/js/spa *.{tsx,ts,jsx,js}
| fi                 fi-* in that source, plus the host documents resources/js/documents/*.html
| laralcn            laralcn-* in that source
| page_prefixes      page-only prefixes in resources/js/spa/pages
| filament_imports   @import of public/css/filament in resources/js/spa/styles/*.css
|
| A page-prefix token preceded by "/" is a URL, not a class. pt-4 / pt-px
| is Tailwind spacing, not the patient pt- prefix.
|
| The script also prints the React-only counts (blade_views, view_calls,
| site_css_lines, dompdf_refs, hardcoded_strings). BladeFreeGuardTest and
| TranslationSourceGuardTest keep them at their ceilings (react-only-ceilings.php).
|
*/

// Production parity copies, to be removed when the pages move to the kit.
const UI_DEBT_PARITY_EXEMPT_FILES = [
    // patient parity
    'resources/js/spa/pages/patient/BookAppointmentPage.tsx',
    'resources/js/spa/pages/patient/HomePage.tsx',
    'resources/js/spa/pages/patient/PatientTrail.test.tsx',
    'resources/js/spa/pages/patient/components/CaseExercisesModal.tsx',
    'resources/js/spa/pages/shared/NotificationsPage.tsx',
    // physio parity
    'resources/js/spa/components/common/SettingsCard.tsx',
    'resources/js/spa/components/common/booking-settings/classes.ts',
    'resources/js/spa/pages/physio/DashboardPage.tsx',
    'resources/js/spa/pages/physio/patients/case/session/ExerciseDetailsModal.tsx',
    // admin parity (frozen Admin Leads page, ported from play)
    'resources/js/spa/pages/admin/LeadForm.tsx',
    'resources/js/spa/pages/admin/LeadImport.tsx',
    // baseline 2026-12-20 (from-play staging), to clean up
    'resources/js/spa/pages/physio/AppointmentsPage.tsx',
    'resources/js/spa/pages/physio/patients/PatientProfilePage.tsx',
    'resources/js/spa/pages/patient/CaseDetailPage.tsx',
    'resources/js/spa/pages/admin/whatsapp-messages/Filters.tsx',
];

function uiDebtRoot(): string
{
    return dirname(__DIR__, 3);
}

/**
 * @return list<string>
 */
function uiDebtCodeFiles(string $directory): array
{
    if (! is_dir($directory)) {
        return [];
    }

    $files = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
    );

    foreach ($iterator as $file) {
        if (! $file->isFile() || $file->isLink()) {
            continue;
        }

        $extension = $file->getExtension();
        if (! in_array($extension, ['tsx', 'ts', 'jsx', 'js'], true)) {
            continue;
        }

        $files[] = $file->getPathname();
    }

    sort($files);

    return $files;
}

/**
 * @param  list<string>  $files  absolute paths
 * @return list<string>
 */
function uiDebtWithoutParityFiles(array $files): array
{
    $root = uiDebtRoot().'/';

    return array_values(array_filter(
        $files,
        static fn (string $file): bool => ! in_array(str_replace($root, '', $file), UI_DEBT_PARITY_EXEMPT_FILES, true),
    ));
}

function uiDebtCountPattern(array $files, string $pattern): int
{
    $count = 0;

    foreach ($files as $file) {
        $found = preg_match_all($pattern, (string) file_get_contents($file));
        $count += $found === false ? 0 : $found;
    }

    return $count;
}

function uiDebtCssLines(string $root): int
{
    $directory = $root.'/public/css/filament';
    if (! is_dir($directory)) {
        return 0;
    }

    $lines = 0;
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
    );

    foreach ($iterator as $file) {
        if (! $file->isFile() || $file->isLink()) {
            continue;
        }

        $lines += substr_count((string) file_get_contents($file->getPathname()), "\n");
    }

    return $lines;
}

function uiDebtFilamentImports(string $root): int
{
    $count = 0;

    foreach (glob($root.'/resources/js/spa/styles/*.css') ?: [] as $file) {
        $text = (string) file_get_contents($file);
        foreach (preg_split("/\n/", $text) ?: [] as $line) {
            if (str_contains($line, '@import') && str_contains($line, 'public/css/filament')) {
                $count++;
            }
        }
    }

    return $count;
}

function uiDebtPagePrefixPattern(): string
{
    // Same alternation as scripts/ui-debt.sh. Longest prefix first.
    return '/(?<![A-Za-z0-9_\/])(?:exercises|analytics|therapist|patients|assigned|template|exercise|physio|system|error|login|notif|plans|admin|appt|plan|strg|stg|pcd|pac|tlb|leg|si|mh|ba|td|pt|pp|cd|cl)-[A-Za-z0-9_-]+/';
}

/**
 * @param  list<string>  $files
 */
function uiDebtPagePrefixes(array $files): int
{
    $count = 0;

    foreach ($files as $file) {
        $found = preg_match_all(uiDebtPagePrefixPattern(), (string) file_get_contents($file), $matches);
        if ($found === false || $found === 0) {
            continue;
        }

        foreach ($matches[0] as $token) {
            if (preg_match('/^pt-(?:[0-9]+(?:\.[0-9]+)?|px)$/', $token) === 1) {
                continue;
            }

            $count++;
        }
    }

    return $count;
}

/**
 * @return array<string, int>
 */
function uiDebtCounts(): array
{
    $root = uiDebtRoot();
    $spa = uiDebtWithoutParityFiles(uiDebtCodeFiles($root.'/resources/js/spa'));
    $pages = uiDebtWithoutParityFiles(uiDebtCodeFiles($root.'/resources/js/spa/pages'));
    $documents = glob($root.'/resources/js/documents/*.html') ?: [];

    return [
        'css_lines' => uiDebtCssLines($root),
        'tm' => uiDebtCountPattern($spa, '/\btm-[A-Za-z0-9_-]+/'),
        'fi' => uiDebtCountPattern($spa, '/\bfi-[A-Za-z0-9_-]+/')
            + uiDebtCountPattern($documents, '/\bfi-[A-Za-z0-9_-]+/'),
        'laralcn' => uiDebtCountPattern($spa, '/\blaralcn-[A-Za-z0-9_-]+/'),
        'page_prefixes' => uiDebtPagePrefixes($pages),
        'filament_imports' => uiDebtFilamentImports($root),
    ];
}

/**
 * @return array<string, int>
 */
function uiDebtScriptCounts(): array
{
    $script = uiDebtRoot().'/scripts/ui-debt.sh';
    $output = [];
    $exit = 0;
    exec('bash '.escapeshellarg($script), $output, $exit);

    expect($exit)->toBe(0, "scripts/ui-debt.sh failed:\n".implode("\n", $output));

    $counts = [];
    foreach ($output as $line) {
        if (preg_match('/^(css_lines|tm|fi|laralcn|page_prefixes|filament_imports) (\d+)$/', $line, $match) !== 1) {
            continue;
        }

        $counts[$match[1]] = (int) $match[2];
    }

    return $counts;
}

test('every ui debt count is 0', function (): void {
    expect(array_filter(uiDebtCounts()))->toBe([]);
});

test('ui debt script prints the same counts as the php guard', function (): void {
    expect(uiDebtScriptCounts())->toBe(uiDebtCounts());
});
