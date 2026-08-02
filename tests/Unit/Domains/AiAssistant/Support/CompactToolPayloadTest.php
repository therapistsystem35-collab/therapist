<?php

declare(strict_types=1);

use App\Domains\AiAssistant\Support\CompactToolPayload;

it('truncates long strings and caps list length', function (): void {
    $out = CompactToolPayload::compact([
        'notes' => 'abcdefghijklmnopqrstuvwxyz',
        'items' => [
            ['id' => 1],
            ['id' => 2],
            ['id' => 3],
        ],
    ], maxString: 12, maxList: 2);

    expect($out['notes'])->toBe('abcdefghijk…')
        ->and($out['items'])->toHaveCount(2)
        ->and($out['items'][0]['id'])->toBe(1);
});
