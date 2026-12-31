<?php

declare(strict_types=1);

use Tests\Unit\Architecture\Support\CrossDomainImportScanner;

/*
|--------------------------------------------------------------------------
| Core → Domain import guard (fail on new)
|--------------------------------------------------------------------------
|
| CrossDomainImportTest covers app/Domains only. This covers app/Core with the same
| rules: a Service/Action/Repository import from a domain must be on
| Support/core-domain-import-allowlist.php. Models, Users and the hub ports the scanner
| excludes are allowed.
|
*/

/**
 * @return list<string>
 */
function coreDomainImportKeys(): array
{
    $rows = (new CrossDomainImportScanner)->trackedCategoryEImports(dirname(__DIR__, 3).'/app/Core', 'Core\\');

    return array_map(
        static fn (array $row): string => $row['owner'].'|'.$row['import'].'|'.$row['file'],
        $rows,
    );
}

/**
 * @return list<string>
 */
function coreDomainImportAllowlist(): array
{
    /** @var list<string> $allowlist */
    $allowlist = require __DIR__.'/Support/core-domain-import-allowlist.php';

    return $allowlist;
}

test('Core gains no new domain Service/Action/Repository imports', function (): void {
    $allowed = array_fill_keys(coreDomainImportAllowlist(), true);
    $illegal = array_values(array_filter(
        coreDomainImportKeys(),
        static fn (string $key): bool => ! isset($allowed[$key]),
    ));

    expect($illegal)->toBeEmpty(
        "New Core → Domain imports are not on tests/Unit/Architecture/Support/core-domain-import-allowlist.php.\n".
        "Keep domain logic in app/Domains, or add the line with the reason.\n\n".
        implode("\n", array_map(static fn (string $key): string => '  '.$key, $illegal)),
    );
});

test('Core allowlist has no stale or duplicate lines', function (): void {
    $allowlist = coreDomainImportAllowlist();

    expect($allowlist)->toHaveCount(count(array_unique($allowlist)))
        ->and(array_values(array_diff($allowlist, coreDomainImportKeys())))->toBe([]);
});
