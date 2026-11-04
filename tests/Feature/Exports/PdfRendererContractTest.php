<?php

declare(strict_types=1);

use App\Core\Render\Interface\IRenderer;
/*
|--------------------------------------------------------------------------
| PDF render contract against the real renderer (R5, Track F)
|--------------------------------------------------------------------------
|
| Excluded from the default run (phpunit.xml `renderer` group); CI's
| renderer-contract job runs it against the renderer image. Locally:
|   RENDERER_URL=http://renderer:3100 RENDERER_TOKEN=… php artisan test --group=renderer tests/Feature/Exports
|
| Every export on a React print template (it has tests/Fixtures/pdf/props/{export}.json)
| prints through Chromium with the page count of its S0 fixture within ±1, every key
| string, and every Arabic string readable (the old PHP renderer printed them in visual order or as ??????).
|
| PDF_TEXT_DUMP=1 writes each export's text to storage/app/pdf-text/{export}.chromium.txt.
|
*/

use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/Support/PdfContractCases.php';

beforeEach(function (): void {
    if ((string) config('renderer.token') === '') {
        $this->markTestSkipped('RENDERER_TOKEN is not set: no renderer to test against.');
    }

    config(['renderer.fake' => false]);
    app()->forgetInstance(IRenderer::class);
    pdfContractSetUp();
});

dataset('react pdf exports', fn (): array => array_combine(
    array_keys(pdfContractExports()),
    array_map(static fn (string $name): array => [$name], array_keys(pdfContractExports())),
));

it('prints the export with the page count and strings of its fixture', function (string $name): void {
    if (! pdfContractIsReact($name)) {
        $this->markTestSkipped("{$name} is still on a Blade view.");
    }

    $fixture = readJsonFixture("tests/Fixtures/pdf/{$name}.json");
    [$render] = pdfContractExports()[$name];
    $bytes = $render(pdfContractSeed());
    $read = pdfContractRead($bytes);

    if (getenv('PDF_TEXT_DUMP') === '1') {
        Storage::build(['driver' => 'local', 'root' => storage_path('app/pdf-text')])->put("{$name}.chromium.txt", $read['text']);
    }

    expect(substr($bytes, 0, 5))->toBe('%PDF-')
        ->and(abs($read['pages'] - (int) $fixture['pages']))->toBeLessThanOrEqual(1, "{$name}: {$read['pages']} pages, the fixture has {$fixture['pages']}");

    foreach ([...$fixture['strings'], ...$fixture['arabic']] as $string) {
        expect($read['text'])->toContain($string);
    }
})->with('react pdf exports')->group('renderer');
