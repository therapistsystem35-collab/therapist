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
| Every export (each is a React print template, with tests/Fixtures/pdf/props/{export}.json)
| prints through Chromium with the page count of its S0 fixture within ±1, every key
| string, and every Arabic string readable (the old PHP renderer printed them in visual order or as ??????).
|
| PDF_TEXT_DUMP=1 writes each export's text to storage/app/pdf-text/{export}.chromium.txt.
|
*/

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Sessions\Models\SessionExercise;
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
    expect(pdfContractIsReact($name))->toBeTrue("{$name} has no props fixture");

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

it('runs a long exercise program to more than one page, every card with its page footer', function (): void {
    $seed = pdfContractSeed();
    $longText = implode("\n", array_fill(0, 12, 'Keep the knee in line with the second toe and breathe steadily.'));

    foreach (range(1, 14) as $index) {
        $exercise = Exercise::query()->create([
            'user_id' => $seed['therapist']->id,
            'name' => 'Long exercise '.$index,
            'instructions' => $longText,
            'is_active' => true,
            'is_default' => false,
        ]);
        SessionExercise::query()->create(['session_id' => $seed['session']->id, 'exercise_id' => $exercise->id, 'sets' => 3, 'reps' => 10]);
    }

    $read = pdfContractRead(pdfContractExports()['exercise-program'][0]($seed));

    expect($read['pages'])->toBeGreaterThan(1)
        ->and($read['text'])->toContain('Long exercise 14')
        ->toContain('Page 1 of '.$read['pages'])
        ->toContain('Page '.$read['pages'].' of '.$read['pages']);
})->group('renderer');
