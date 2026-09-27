<?php

declare(strict_types=1);

use App\Domains\Storage\Support\DocumentUploadValidator;
use Illuminate\Http\UploadedFile;

it('accepts files at or under the 20MB limit', function (): void {
    $exactLimitBytes = 20_971_520; // 20 MB
    $file = UploadedFile::fake()->create('scan.pdf', $exactLimitBytes / 1024, 'application/pdf');

    expect(fn () => DocumentUploadValidator::validate($file))->not->toThrow(InvalidArgumentException::class);
});

it('rejects files exceeding the 20MB limit', function (): void {
    $overLimitBytes = 20_971_521; // 20 MB + 1 byte
    $file = UploadedFile::fake()->create('scan.pdf', (int) ceil($overLimitBytes / 1024), 'application/pdf');

    expect(fn () => DocumentUploadValidator::validate($file))
        ->toThrow(InvalidArgumentException::class, 'File exceeds the maximum allowed size of 20 MB.');
});

it('rejects empty files', function (): void {
    $file = UploadedFile::fake()->create('empty.pdf', 0, 'application/pdf');

    expect(fn () => DocumentUploadValidator::validate($file))
        ->toThrow(InvalidArgumentException::class, 'File exceeds the maximum allowed size of 20 MB.');
});

it('reports correct maxFileSize in bytes', function (): void {
    expect(DocumentUploadValidator::maxFileSize())->toBe(20_971_520);
});
