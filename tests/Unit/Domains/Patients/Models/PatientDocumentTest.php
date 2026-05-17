<?php

declare(strict_types=1);

use App\Domains\Patients\Models\PatientDocument;

it('displays formatted file size with fallback to byte formatter', function (): void {
    $withFormatted = new PatientDocument([
        'formatted_file_size' => '103.60 KB',
        'file_size' => 106086,
    ]);

    $withBytesOnly = new PatientDocument([
        'file_size' => 106086,
    ]);

    $withoutSize = new PatientDocument;

    expect($withFormatted->displayFileSize())->toBe('103.60 KB')
        ->and($withBytesOnly->displayFileSize())->toBe('103.60 KB')
        ->and($withoutSize->displayFileSize())->toBe('—');
});
