<?php

declare(strict_types=1);

use App\Domains\Storage\Services\R2ObjectCleanupService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

it('keeps the object when the transaction that deleted its rows rolls back', function (): void {
    Storage::fake('r2');
    Storage::disk('r2')->put('patients/1/rollback.pdf', 'object', 'private');

    expect(fn () => DB::transaction(function (): void {
        app(R2ObjectCleanupService::class)->deleteIfUnreferenced(
            storedPath: 'patients/1/rollback.pdf',
            pendingDeleteIds: [],
            sourceType: 'patient_document',
            sourceId: 1,
            actorId: null,
        );

        throw new RuntimeException('row delete failed');
    }))->toThrow(RuntimeException::class, 'row delete failed');

    Storage::disk('r2')->assertExists('patients/1/rollback.pdf');
});

it('deletes the object only once the transaction commits', function (): void {
    Storage::fake('r2');
    Storage::disk('r2')->put('patients/1/commit.pdf', 'object', 'private');

    DB::transaction(function (): void {
        app(R2ObjectCleanupService::class)->deleteIfUnreferenced(
            storedPath: 'patients/1/commit.pdf',
            pendingDeleteIds: [],
            sourceType: 'patient_document',
            sourceId: 1,
            actorId: null,
        );

        Storage::disk('r2')->assertExists('patients/1/commit.pdf');
    });

    Storage::disk('r2')->assertMissing('patients/1/commit.pdf');
});
