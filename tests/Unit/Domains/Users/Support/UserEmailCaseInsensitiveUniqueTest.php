<?php

declare(strict_types=1);

use App\Domains\Users\Enums\UserRole;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Independent pgsql sessions for users.email lower() uniqueness proofs.
 */
function registerUserEmailProbeConnection(string $name): void
{
    config([
        "database.connections.{$name}" => config('database.connections.pgsql'),
    ]);

    DB::purge($name);
}

describe('users.email case-insensitive uniqueness', function (): void {
    it('rejects a case-variant duplicate email at the database level', function (): void {
        registerUserEmailProbeConnection('pgsql_email_setup');
        registerUserEmailProbeConnection('pgsql_email_a');
        registerUserEmailProbeConnection('pgsql_email_b');

        $setup = DB::connection('pgsql_email_setup');
        $connA = DB::connection('pgsql_email_a');
        $connB = DB::connection('pgsql_email_b');

        $now = now()->toDateTimeString();
        $suffix = Str::lower(Str::random(6));
        $baseEmail = "Case.Variant.{$suffix}@theralink.test";

        try {
            $connA->beginTransaction();
            $connA->table('users')->insert([
                'first_name' => 'First',
                'last_name' => 'Email',
                'email' => $baseEmail,
                'password' => bcrypt('secret'),
                'role' => UserRole::Therapist->value,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $connA->commit();

            $connB->beginTransaction();

            $threwUnique = false;
            try {
                $connB->table('users')->insert([
                    'first_name' => 'Second',
                    'last_name' => 'Email',
                    'email' => strtolower($baseEmail),
                    'password' => bcrypt('secret'),
                    'role' => UserRole::Therapist->value,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } catch (UniqueConstraintViolationException) {
                $threwUnique = true;
            }

            expect($threwUnique)->toBeTrue();

            $connB->rollBack();

            expect(
                $setup->table('users')
                    ->whereRaw('LOWER(email) = ?', [strtolower($baseEmail)])
                    ->count()
            )->toBe(1);
        } finally {
            $setup->table('users')
                ->whereRaw('LOWER(email) = ?', [strtolower($baseEmail)])
                ->delete();

            DB::purge('pgsql_email_a');
            DB::purge('pgsql_email_b');
            DB::purge('pgsql_email_setup');
        }
    });
});
