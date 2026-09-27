<?php

declare(strict_types=1);

use App\Domains\Storage\DTO\DocumentUploadPlan;
use App\Domains\Storage\DTO\HashedUploadBytes;
use App\Domains\Storage\Exceptions\UploadRateLimitException;
use App\Domains\Storage\Support\DocumentUploadPipeline;
use App\Domains\Storage\Support\PatientDocumentStorage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;

it('rate limits admin uploads by default', function (): void {
    RateLimiter::clear('upload:admin:9');

    $mockDisk = \Mockery::mock(Filesystem::class);
    $mockDisk->shouldReceive('put')->andReturnTrue();
    Storage::forgetDisk(PatientDocumentStorage::DISK);
    Storage::set(PatientDocumentStorage::DISK, $mockDisk);

    $pipeline = app(DocumentUploadPipeline::class);
    $bytes = new HashedUploadBytes(
        contents: 'img',
        size: 3,
        hash: hash('sha256', 'img'),
        originalName: 'a.webp',
        extension: 'webp',
    );

    for ($i = 0; $i < 20; $i++) {
        $pipeline->run(
            new DocumentUploadPlan(
                therapistProfileId: null,
                uploaderIsAdmin: true,
                uploadedBy: 9,
                existingPath: null,
                buildPath: static fn (string $extension): string => "exercises/library/{$i}.{$extension}",
            ),
            $bytes,
            static fn (string $path, HashedUploadBytes $hashed): string => $path,
        );
    }

    expect(fn () => $pipeline->run(
        new DocumentUploadPlan(
            therapistProfileId: null,
            uploaderIsAdmin: true,
            uploadedBy: 9,
            existingPath: null,
            buildPath: static fn (string $extension): string => "exercises/library/overflow.{$extension}",
        ),
        $bytes,
        static fn (string $path, HashedUploadBytes $hashed): string => $path,
    ))->toThrow(UploadRateLimitException::class);
});

it('skips admin rate limit when bypassRateLimit is true', function (): void {
    RateLimiter::clear('upload:admin:11');

    $mockDisk = \Mockery::mock(Filesystem::class);
    $mockDisk->shouldReceive('put')->times(25)->andReturnTrue();
    Storage::forgetDisk(PatientDocumentStorage::DISK);
    Storage::set(PatientDocumentStorage::DISK, $mockDisk);

    $pipeline = app(DocumentUploadPipeline::class);
    $bytes = new HashedUploadBytes(
        contents: 'img',
        size: 3,
        hash: hash('sha256', 'img'),
        originalName: 'a.webp',
        extension: 'webp',
    );

    for ($i = 0; $i < 25; $i++) {
        $result = $pipeline->run(
            new DocumentUploadPlan(
                therapistProfileId: null,
                uploaderIsAdmin: true,
                uploadedBy: 11,
                existingPath: null,
                buildPath: static fn (string $extension): string => "exercises/library/bypass-{$i}.{$extension}",
                bypassRateLimit: true,
            ),
            $bytes,
            static fn (string $path, HashedUploadBytes $hashed): string => $path,
        );

        expect($result)->toBe("exercises/library/bypass-{$i}.webp");
    }
});
