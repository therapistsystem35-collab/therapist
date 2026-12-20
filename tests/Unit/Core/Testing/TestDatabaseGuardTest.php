<?php

declare(strict_types=1);

it('refuses the dev database and any non-test database name', function (string $name): void {
    expect(fn () => assertSafeTestDatabase($name))->toThrow(RuntimeException::class, 'DANGER');
})->with(['therapist', 'therapist_prod', 'testing_therapist', 'theralink', 'therapist_testing-x', 'therapist_testing_Agent', '']);

it('accepts test database names', function (string $name): void {
    assertSafeTestDatabase($name);
    expect(true)->toBeTrue();
})->with(['therapist_testing', 'theralink_test', 'therapist_testing_iso', 'therapist_testing_booking', 'therapist_testing_agent2', 'therapist_testing_iso_test_3']);

it('is wired into Pest.php before the app boots', function (): void {
    $pest = file_get_contents(base_path('tests/Pest.php'));

    expect(strpos($pest, 'assertSafeTestDatabase('))->toBeLessThan(strpos($pest, 'pest()->extend('));
});

it('is running against a database the guard accepts', function (): void {
    assertSafeTestDatabase((string) getenv('DB_DATABASE'));
    expect(getenv('DB_DATABASE'))->not->toBe('therapist');
});
