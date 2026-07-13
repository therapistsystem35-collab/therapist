<?php

declare(strict_types=1);

use App\Core\Export\SpreadsheetFormulaGuard;

it('prefixes spreadsheet formula trigger characters with a single quote', function (string $input, string $expected): void {
    expect(SpreadsheetFormulaGuard::sanitize($input))->toBe($expected);
})->with([
    ['=HYPERLINK("http://evil.example","click")', "'=HYPERLINK(\"http://evil.example\",\"click\")"],
    ['+1234', "'+1234"],
    ['-Discount', "'-Discount"],
    ['@SUM(A1:A2)', "'@SUM(A1:A2)"],
    ["\ttabbed", "'\ttabbed"],
    ["\rcarriage", "'\rcarriage"],
]);

it('prefixes command-style spreadsheet payloads with a single quote', function (): void {
    $payload = '=cmd|'."'".'/c calc'."'".'!A1';

    expect(SpreadsheetFormulaGuard::sanitize($payload))->toBe("'".$payload);
});

it('leaves safe free-text values unchanged', function (string $input): void {
    expect(SpreadsheetFormulaGuard::sanitize($input))->toBe($input);
})->with([
    'Jane Doe',
    'Patient-123',
    '100 Main Street',
    'normal@email.com',
    '50%',
]);

it('sanitizes only configured text columns in export rows', function (): void {
    $rows = [
        ['=Jane Doe', 12, '+96170000000'],
        ['Bob', 3, '555-0100'],
    ];

    $sanitized = SpreadsheetFormulaGuard::sanitizeRows($rows, [0, 2]);

    expect($sanitized)->toBe([
        ["'=Jane Doe", 12, "'+96170000000"],
        ['Bob', 3, '555-0100'],
    ]);
});

it('does not mutate non-string cell values', function (): void {
    expect(SpreadsheetFormulaGuard::sanitizeCell(42))->toBe(42)
        ->and(SpreadsheetFormulaGuard::sanitizeCell(null))->toBeNull();
});
