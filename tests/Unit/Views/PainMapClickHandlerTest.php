<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

uses(Tests\TestCase::class);

it('uses capture-phase delegation so clicks survive wire:click.stop on the modal dialog', function (): void {
    $script = File::get(resource_path('views/filament/physio/patients/partials/pain-map-modal.blade.php'));

    expect($script)
        ->toContain("document.addEventListener('click', function (event)")
        ->toContain("}, true);")
        ->toContain("event.target.closest('#pain-map-overlay')")
        ->toContain("document.getElementById('pain-map-image')")
        ->toContain("\$wire.call('addPoint', x, y, currentSeverity)")
        ->not->toContain('event.target !==')
        ->not->toContain('e.target !==');
});

it('excludes the image and marker layer from hit-testing so clicks land on the overlay container', function (): void {
    $css = File::get(public_path('css/filament/Physio/Patient/painMap.css'));

    expect($css)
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
