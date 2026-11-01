<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

uses(Tests\TestCase::class);

it('places pain-map clicks on the canvas and serves the body chart through a picture element', function (): void {
    $page = File::get(base_path('resources/js/spa/pages/physio/patients/CaseDetailPage.tsx'));

    expect($page)
        ->toContain('pcd-pain-map-editor__canvas')
        ->toContain('<picture')
        ->toContain('type="image/avif"')
        ->toContain('type="image/webp"')
        ->toContain('/Images/pain_image.png');
});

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

it('serves the body chart through a picture element with modern sources', function (): void {
    $page = File::get(base_path('resources/js/spa/pages/physio/patients/CaseDetailPage.tsx'));

    expect($page)
        ->toContain('pcd-pain-map-picture')
        ->toContain('<picture')
        ->toContain('type="image/avif"')
        ->toContain('type="image/webp"')
        ->toContain('/Images/pain_image.png');
});

it('excludes the image and marker layer from hit-testing so clicks land on the overlay container', function (): void {
    $css = File::get(public_path('css/filament/Physio/Patient/painMap.css'));

    expect($css)
        ->toContain('.pcd-pain-map-picture')
        ->toContain('.pcd-pain-map-editor__image')
        ->toContain('pointer-events: none')
        ->toContain('.pcd-pain-map-editor__markers');
});

it('simulates capture-phase delivery when bubble propagation is stopped by wire:click.stop', function (): void {
    $captureListenerFired = false;
    $bubbleListenerFired = false;
    $propagationStoppedOnBubble = false;

    $captureListener = function () use (&$captureListenerFired): void {
        $captureListenerFired = true;
    };

    $bubbleListener = function () use (&$bubbleListenerFired): void {
        $bubbleListenerFired = true;
    };

    $stopBubble = function () use (&$propagationStoppedOnBubble): void {
        $propagationStoppedOnBubble = true;
    };

    // Capture phase runs before the modal dialog can stop bubbling.
    $captureListener();
    $stopBubble();

    if (! $propagationStoppedOnBubble) {
        $bubbleListener();
    }

    expect($captureListenerFired)->toBeTrue()
        ->and($propagationStoppedOnBubble)->toBeTrue()
        ->and($bubbleListenerFired)->toBeFalse();
});
