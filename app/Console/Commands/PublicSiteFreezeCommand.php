<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;
use Throwable;

/**
 * Batch J0 — design freeze pack for quiet public → React transfer.
 * Writes checksums, CSS snapshots, and HTML goldens under docs/.../public-freeze/.
 */
final class PublicSiteFreezeCommand extends Command
{
    protected $signature = 'public:freeze
                            {--skip-golden : Only checksums + CSS snapshots}
                            {--skip-css-copy : Only checksums + goldens}';

    protected $description = 'Export public-site design freeze (checksums, CSS snapshots, HTML goldens)';

    /** @var list<string> */
    private const CSS_FILES = [
        'css/filament/public/home.css',
        'css/filament/public/about.css',
        'css/filament/public/policies.css',
        'css/filament/public/contact.css',
        'css/filament/public/blog.css',
        'css/filament/public/waiting-list.css',
        'css/public-home.css',
        'css/public/contact-phone-picker.css',
    ];

    /** @var list<string> */
    private const FONT_FILES = [
        'fonts/manrope/manrope-latin-wght-normal.woff2',
        'fonts/ibm-plex-sans-arabic/ibm-plex-sans-arabic-wght-normal.woff2',
    ];

    /** @var list<array{locale: string, path: string, file: string}> */
    private const GOLDENS = [
        ['locale' => 'en', 'path' => '/en/home', 'file' => 'en-home.html'],
        ['locale' => 'ar', 'path' => '/ar/home', 'file' => 'ar-home.html'],
        ['locale' => 'en', 'path' => '/en/about', 'file' => 'en-about.html'],
        ['locale' => 'ar', 'path' => '/ar/about', 'file' => 'ar-about.html'],
        ['locale' => 'en', 'path' => '/en/policies', 'file' => 'en-policies.html'],
        ['locale' => 'ar', 'path' => '/ar/policies', 'file' => 'ar-policies.html'],
        ['locale' => 'en', 'path' => '/en/contact', 'file' => 'en-contact.html'],
        ['locale' => 'ar', 'path' => '/ar/contact', 'file' => 'ar-contact.html'],
    ];

    public function handle(): int
    {
        // CLI freeze often runs outside Docker — avoid Redis/session for page render.
        config([
            'cache.default' => 'array',
            'session.driver' => 'array',
            'queue.default' => 'sync',
        ]);
        Cache::setDefaultDriver('array');

        $root = base_path('docs/[09] Sweid/react-conversion/public-freeze');
        $cssDir = $root.'/css';
        $goldenDir = $root.'/golden';

        File::ensureDirectoryExists($cssDir);
        File::ensureDirectoryExists($goldenDir);
        File::ensureDirectoryExists($root.'/screenshots');

        $checksumLines = [];
        $manifestRows = [];

        foreach ([...self::CSS_FILES, ...self::FONT_FILES] as $relative) {
            $absolute = public_path($relative);
            if (! is_file($absolute)) {
                $this->error("Missing freeze asset: public/{$relative}");

                return self::FAILURE;
            }
            $hash = hash_file('sha256', $absolute);
            $checksumLines[] = "{$hash}  public/{$relative}";
            $manifestRows[] = ['path' => "public/{$relative}", 'sha256' => $hash, 'bytes' => (string) filesize($absolute)];
        }

        foreach ($this->imageFiles() as $relative) {
            $absolute = public_path($relative);
            $hash = hash_file('sha256', $absolute);
            $checksumLines[] = "{$hash}  public/{$relative}";
            $manifestRows[] = ['path' => "public/{$relative}", 'sha256' => $hash, 'bytes' => (string) filesize($absolute)];
        }

        foreach (File::allFiles(lang_path('en/public')) as $file) {
            $relative = 'lang/en/public/'.$file->getFilename();
            $hash = hash_file('sha256', $file->getPathname());
            $checksumLines[] = "{$hash}  {$relative}";
            $manifestRows[] = ['path' => $relative, 'sha256' => $hash, 'bytes' => (string) $file->getSize()];
        }
        foreach (File::allFiles(lang_path('ar/public')) as $file) {
            $relative = 'lang/ar/public/'.$file->getFilename();
            $hash = hash_file('sha256', $file->getPathname());
            $checksumLines[] = "{$hash}  {$relative}";
            $manifestRows[] = ['path' => $relative, 'sha256' => $hash, 'bytes' => (string) $file->getSize()];
        }

        sort($checksumLines);
        File::put($root.'/checksums.sha256', implode("\n", $checksumLines)."\n");
        $this->writeManifest($root.'/MANIFEST.md', $manifestRows);
        $this->info('Wrote checksums.sha256 + MANIFEST.md');

        if (! $this->option('skip-css-copy')) {
            foreach (self::CSS_FILES as $relative) {
                $target = $cssDir.'/'.str_replace('/', '__', $relative);
                File::copy(public_path($relative), $target);
                $this->line("CSS snapshot: {$target}");
            }
        }

        if (! $this->option('skip-golden')) {
            foreach (self::GOLDENS as $golden) {
                $html = $this->captureHtml($golden['path']);
                if ($html === null) {
                    $this->error("Failed to render golden for {$golden['path']}");

                    return self::FAILURE;
                }
                $normalized = $this->normalizeGoldenHtml($html);
                File::put($goldenDir.'/'.$golden['file'], $normalized);
                $this->line("Golden: {$golden['file']} (".strlen($normalized).' bytes)');
            }
        }

        $this->info('Public freeze complete → '.$root);

        return self::SUCCESS;
    }

    /** @return list<string> */
    private function imageFiles(): array
    {
        $files = ['Images/homepage.webp'];
        $spin = public_path('Images/spin-images');
        if (is_dir($spin)) {
            foreach (File::files($spin) as $file) {
                $files[] = 'Images/spin-images/'.$file->getFilename();
            }
        }

        return $files;
    }

    private function captureHtml(string $path): ?string
    {
        // Prefer view render — CLI often lacks Docker Redis/Postgres used by full HTTP stack.
        $viaView = $this->captureHtmlViaView($path);
        if ($viaView !== null) {
            return $viaView;
        }

        try {
            $symfony = SymfonyRequest::create($path, 'GET');
            $request = Request::createFromBase($symfony);
            $response = app()->handle($request);
            $status = $response->getStatusCode();
            if ($status !== 200) {
                $this->warn("HTTP {$status} for {$path}");

                return null;
            }

            return $response->getContent() ?: null;
        } catch (Throwable $e) {
            $this->warn("HTTP capture failed for {$path}: {$e->getMessage()}");

            return null;
        }
    }

    private function captureHtmlViaView(string $path): ?string
    {
        if (! preg_match('#^/(en|ar)/(home|about|policies|contact)$#', $path, $m)) {
            return null;
        }

        $locale = $m[1];
        $page = $m[2];
        App::setLocale($locale);
        view()->share([
            'locale' => $locale,
            'direction' => $locale === 'ar' ? 'rtl' : 'ltr',
            'errors' => new ViewErrorBag(new MessageBag),
        ]);

        try {
            return match ($page) {
                'about' => view('public.about')->render(),
                'policies' => view('public.policies')->render(),
                'contact' => view('public.contact', $this->contactViewData($path))->render(),
                'home' => view('public.home', [
                    'plansPreview' => $this->homePlansPreview(),
                    'showWaitingList' => $this->homeShowWaitingList(),
                ])->render(),
                default => null,
            };
        } catch (Throwable $e) {
            $this->warn("View fallback failed for {$path}: {$e->getMessage()}");

            return null;
        }
    }

    /** @return array<string, mixed> */
    private function contactViewData(string $path): array
    {
        $request = Request::create($path, 'GET');
        $request->setLaravelSession(app('session')->driver());
        $request->session()->start();

        try {
            return app(\App\Domains\PublicIntake\Submissions\Support\ContactPageData::class)
                ->make($request);
        } catch (Throwable $e) {
            $this->warn('ContactPageData failed — using stub token: '.$e->getMessage());

            return [
                'contactEmail' => (string) config('contact.to_email'),
                'contactError' => null,
                'enquiryTypes' => \App\Domains\PublicIntake\Submissions\Enums\ContactEnquiryType::options(),
                'formToken' => 'FREEZE.CONTACT.TOKEN',
                'formValues' => [],
            ];
        }
    }

    /** @return array{periods: list<mixed>, plans: list<mixed>} */
    private function homePlansPreview(): array
    {
        try {
            return app(\App\Domains\Subscriptions\Services\SubscriptionPlanPreviewService::class)
                ->buildPreviewPayload(activeOnly: true);
        } catch (Throwable) {
            $this->warn('plansPreview unavailable (DB) — golden uses empty plans payload');

            return ['periods' => [], 'plans' => []];
        }
    }

    private function homeShowWaitingList(): bool
    {
        try {
            return app(\App\Domains\PublicIntake\Submissions\Support\WaitingListVisibility::class)->isOpen();
        } catch (Throwable) {
            return false;
        }
    }

    private function normalizeGoldenHtml(string $html): string
    {
        // Strip volatile tokens so goldens are re-diffable across local runs.
        $html = preg_replace('/\snonce="[^"]*"/i', '', $html) ?? $html;
        $html = preg_replace('/\?v=\d+/', '?v=FREEZE', $html) ?? $html;
        $html = preg_replace('/name="csrf-token"\s+content="[^"]*"/i', 'name="csrf-token" content="FREEZE"', $html) ?? $html;
        $html = preg_replace('/value="[A-Za-z0-9]{40}"/', 'value="FREEZE"', $html) ?? $html;

        return $html;
    }

    /**
     * @param  list<array{path: string, sha256: string, bytes: string}>  $rows
     */
    private function writeManifest(string $path, array $rows): void
    {
        $generated = now()->toIso8601String();
        $lines = [
            '# Public site design freeze — MANIFEST',
            '',
            "**Generated:** {$generated} via `php artisan public:freeze`",
            '',
            'Baseline for Batch J quiet React transfer. Live Blade remains production until per-route flip.',
            '',
            '## Checksums',
            '',
            '| Path | Bytes | SHA-256 |',
            '|------|------:|---------|',
        ];
        usort($rows, fn (array $a, array $b): int => $a['path'] <=> $b['path']);
        foreach ($rows as $row) {
            $lines[] = "| `{$row['path']}` | {$row['bytes']} | `{$row['sha256']}` |";
        }
        $lines[] = '';
        $lines[] = 'Full checksum file: [`checksums.sha256`](./checksums.sha256)';
        $lines[] = 'CSS snapshots: [`css/`](./css/)';
        $lines[] = 'HTML goldens: [`golden/`](./golden/)';
        $lines[] = 'Route / viewport matrix: [`ROUTE-MATRIX.md`](./ROUTE-MATRIX.md)';
        $lines[] = 'Screenshots: [`screenshots/README.md`](./screenshots/README.md) (binaries optional / gitignored)';
        $lines[] = '';

        File::put($path, implode("\n", $lines));
    }
}
