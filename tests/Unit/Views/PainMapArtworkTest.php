<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

uses(Tests\TestCase::class);

it('ships compressed avif and webp artwork with a png fallback', function (): void {
    $png = public_path('Images/pain_image.png');
    $webp = public_path('Images/pain_image.webp');
    $avif = public_path('Images/pain_image.avif');

    expect($png)->toBeFile()
        ->and($webp)->toBeFile()
        ->and($avif)->toBeFile()
        ->and(public_path('Images/pain_image-thumb.webp'))->toBeFile()
        ->and(public_path('Images/pain_image-thumb.avif'))->toBeFile()
        ->and(filesize($webp))->toBeLessThan(filesize($png))
        ->and(filesize($avif))->toBeLessThan(filesize($webp));
});

it('excludes the picture, image and marker layer from hit-testing so clicks land on the editor container', function (string $selector): void {
    $css = File::get(base_path('resources/js/spa/components/common/canvas/pain-map/painMap.css'));

    expect(preg_match('/'.preg_quote($selector, '/').'\s*\{([^}]*)\}/', $css, $rule))->toBe(1)
        ->and($rule[1])->toContain('pointer-events: none');
})->with(['.pcd-pain-map-picture', '.pcd-pain-map-editor__image', '.pcd-pain-map-editor__markers']);
