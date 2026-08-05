<?php

declare(strict_types=1);

use App\Domains\Exercises\Support\ExerciseDocumentCategoryResolver;

it('resolves pdf from mime or extension', function (): void {
    expect(ExerciseDocumentCategoryResolver::resolve('application/pdf', 'bin'))->toBe('pdf')
        ->and(ExerciseDocumentCategoryResolver::resolve('application/octet-stream', 'pdf'))->toBe('pdf');
});

it('resolves image from mime or extension', function (): void {
    expect(ExerciseDocumentCategoryResolver::resolve('image/png', ''))->toBe('image')
        ->and(ExerciseDocumentCategoryResolver::resolve('', 'webp'))->toBe('image');
});

it('prefers file extension over a wrong stored category', function (): void {
    expect(ExerciseDocumentCategoryResolver::resolveFromStored('pdf', 'case-report.pdf', 'image'))->toBe('pdf')
        ->and(ExerciseDocumentCategoryResolver::resolveFromStored('png', 'photo.png', 'document'))->toBe('image')
        ->and(ExerciseDocumentCategoryResolver::resolveFromStored('', 'notes.docx', 'document'))->toBe('document');
});
