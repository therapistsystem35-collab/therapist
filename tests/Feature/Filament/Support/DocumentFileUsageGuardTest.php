<?php

declare(strict_types=1);

use App\Domains\Storage\Models\FileUsage;
use App\Domains\Users\Models\User;
use App\Filament\Support\DocumentFileUsageGuard;

it('skips authorize when no FileUsage row exists for the path', function (): void {
    $called = false;

    DocumentFileUsageGuard::authorizeDeleteIfPresent(
        'missing/path.pdf',
        function () use (&$called): void {
            $called = true;
        },
    );

    expect($called)->toBeFalse();
});

it('authorizes delete when a FileUsage row exists', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $usage = FileUsage::query()->create([
        'user_id' => $admin->id,
        'uploaded_by' => $admin->id,
        'source_type' => 'patient_document',
        'source_id' => 1,
        'file_name' => 'doc.pdf',
        'file_size' => 100,
        'file_path' => 'tests/doc-guard-'.uniqid('', true).'.pdf',
    ]);

    $abilities = [];

    DocumentFileUsageGuard::authorizeDeleteIfPresent(
        (string) $usage->file_path,
        function (string $ability, mixed $model) use (&$abilities, $usage): void {
            $abilities[] = [$ability, $model instanceof FileUsage ? (int) $model->id : null];
            expect($ability)->toBe('delete')
                ->and($model)->toBeInstanceOf(FileUsage::class)
                ->and((int) $model->id)->toBe((int) $usage->id);
        },
    );

    expect($abilities)->toBe([['delete', (int) $usage->id]]);
});
