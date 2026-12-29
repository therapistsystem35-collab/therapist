<?php

declare(strict_types=1);
use Tests\TestCase;

uses(TestCase::class);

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
