<?php

declare(strict_types=1);

use App\Support\Localization\TranslationJsonExporter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/*
| lang/*.php is the only translation source (8-react-only-frontend-plan.md, R7).
| `npm run build` runs `php artisan i18n:export` before Vite, inside an image with
| no database, so the command must only read lang files.
*/

beforeEach(function (): void {
    $this->exportPath = sys_get_temp_dir().'/i18n-export-'.bin2hex(random_bytes(6));
});

afterEach(function (): void {
    File::deleteDirectory($this->exportPath);
});

/**
 * @param  array<mixed>  $messages
 * @return list<string>
 */
function i18nExportFlatKeys(array $messages, string $prefix = ''): array
{
    $keys = [];

    foreach ($messages as $key => $value) {
        if (is_array($value)) {
            $keys = [...$keys, ...i18nExportFlatKeys($value, $prefix.$key.'.')];

            continue;
        }

        $keys[] = $prefix.$key;
    }

    sort($keys);

    return $keys;
}

test('it writes one json file per locale and group', function (): void {
    $this->artisan('i18n:export', ['--path' => $this->exportPath])->assertSuccessful();

    $expected = [];
    foreach (['en', 'ar'] as $locale) {
        foreach (glob(lang_path($locale.'/*.php')) ?: [] as $file) {
            $expected[] = $locale.'/'.basename($file, '.php').'.json';
        }
    }
    sort($expected);

    $written = collect(File::allFiles($this->exportPath))
        ->map(fn (SplFileInfo $file): string => str_replace('\\', '/', $file->getRelativePathname()))
        ->sort()
        ->values()
        ->all();

    expect($written)->toBe($expected)
        ->and($written)->toContain('en/site.json', 'ar/site.json', 'en/kit.json', 'en/marketing.json', 'en/blog.json');

    $site = json_decode((string) file_get_contents($this->exportPath.'/en/site.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($site['nav']['home'])->toBe(__('site.nav.home', [], 'en'));

    $arabic = json_decode((string) file_get_contents($this->exportPath.'/ar/site.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($arabic['nav']['home'])->toBe(__('site.nav.home', [], 'ar'));
});

test('en and ar have the same keys in every group', function (): void {
    $this->artisan('i18n:export', ['--path' => $this->exportPath])->assertSuccessful();

    $gaps = [];
    foreach (glob($this->exportPath.'/en/*.json') ?: [] as $english) {
        $group = basename($english);
        $arabic = $this->exportPath.'/ar/'.$group;

        $englishKeys = i18nExportFlatKeys(json_decode((string) file_get_contents($english), true, flags: JSON_THROW_ON_ERROR));
        $arabicKeys = i18nExportFlatKeys(json_decode((string) file_get_contents($arabic), true, flags: JSON_THROW_ON_ERROR));

        foreach (array_diff($englishKeys, $arabicKeys) as $key) {
            $gaps[] = "ar missing {$group}: {$key}";
        }
        foreach (array_diff($arabicKeys, $englishKeys) as $key) {
            $gaps[] = "en missing {$group}: {$key}";
        }
    }

    expect($gaps)->toBe([]);
});

test('it writes only inside the output folder and removes stale files', function (): void {
    File::ensureDirectoryExists($this->exportPath.'/en');
    file_put_contents($this->exportPath.'/en/removed-group.json', '{}');

    $this->artisan('i18n:export', ['--path' => $this->exportPath])->assertSuccessful();

    expect(is_file($this->exportPath.'/en/removed-group.json'))->toBeFalse()
        ->and(collect(File::directories($this->exportPath))->map(fn (string $path): string => basename($path))->sort()->values()->all())
        ->toBe(['ar', 'en']);
});

test('it never touches the database', function (): void {
    $queries = 0;
    DB::listen(function () use (&$queries): void {
        $queries++;
    });

    $this->artisan('i18n:export', ['--path' => $this->exportPath])->assertSuccessful();

    expect($queries)->toBe(0);
});

test('the output is stable between runs', function (): void {
    $this->artisan('i18n:export', ['--path' => $this->exportPath])->assertSuccessful();
    $first = (string) file_get_contents($this->exportPath.'/en/marketing.json');

    $this->artisan('i18n:export', ['--path' => $this->exportPath])->assertSuccessful();

    expect((string) file_get_contents($this->exportPath.'/en/marketing.json'))->toBe($first);
});

test('it fails when a group exists in one locale only', function (): void {
    $lang = $this->exportPath.'-lang';
    File::ensureDirectoryExists($lang.'/en');
    File::ensureDirectoryExists($lang.'/ar');
    file_put_contents($lang.'/en/only.php', "<?php return ['a' => 'b'];");

    try {
        expect(fn () => app(TranslationJsonExporter::class)->export($lang, $this->exportPath))
            ->toThrow(RuntimeException::class, 'Lang groups differ');
    } finally {
        File::deleteDirectory($lang);
    }
});

test('it refuses nested lang folders', function (): void {
    $lang = $this->exportPath.'-lang';
    File::ensureDirectoryExists($lang.'/en/public');
    File::ensureDirectoryExists($lang.'/ar');

    try {
        expect(fn () => app(TranslationJsonExporter::class)->export($lang, $this->exportPath))
            ->toThrow(RuntimeException::class, 'Nested lang group folder');
    } finally {
        File::deleteDirectory($lang);
    }
});
