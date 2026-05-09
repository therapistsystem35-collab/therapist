<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /**
         * Postgres note:
         * - Laravel's $table->enum() maps to a VARCHAR + CHECK constraint on pgsql.
         * - Column `change()` requires doctrine/dbal, which is not installed here.
         * - So we normalize by adding/replacing explicit CHECK constraints.
         *
         * SQLite (used by tests) already enforces these enums via CHECK constraints
         * generated from the original `enum()` schema, and does not support
         * `ALTER TABLE ... ALTER COLUMN`. Skip there.
         */
        if (! $this->isPostgres()) {
            return;
        }

        // users.role
        DB::statement("ALTER TABLE users ALTER COLUMN role SET DEFAULT 'therapist'");
        $this->replaceCheckConstraint(
            table: 'users',
            constraint: 'users_role_check',
            sql: "CHECK (role IN ('admin','therapist','patient'))"
        );

        // therapist_profiles.type
        $this->replaceCheckConstraint(
            table: 'therapist_profiles',
            constraint: 'therapist_profiles_type_check',
            sql: "CHECK (type IN ('Physical Therapist'))"
        );

        // subscriptions.status
        DB::statement("ALTER TABLE subscriptions ALTER COLUMN status SET DEFAULT 'trial'");
        $this->replaceCheckConstraint(
            table: 'subscriptions',
            constraint: 'subscriptions_status_check',
            sql: "CHECK (status IN ('active','trial','expired','cancelled','suspended'))"
        );

        // payments.status
        DB::statement("ALTER TABLE payments ALTER COLUMN status SET DEFAULT 'pending'");
        $this->replaceCheckConstraint(
            table: 'payments',
            constraint: 'payments_status_check',
            sql: "CHECK (status IN ('pending','paid','failed','overdue','refunded'))"
        );
    }

    public function down(): void
    {
        if (! $this->isPostgres()) {
            return;
        }

        // Down migrations relax enum checks back to unconstrained strings.
        $this->dropConstraintIfExists('users', 'users_role_check');
        DB::statement('ALTER TABLE users ALTER COLUMN role DROP DEFAULT');

        $this->dropConstraintIfExists('therapist_profiles', 'therapist_profiles_type_check');

        $this->dropConstraintIfExists('subscriptions', 'subscriptions_status_check');
        DB::statement('ALTER TABLE subscriptions ALTER COLUMN status DROP DEFAULT');

        $this->dropConstraintIfExists('payments', 'payments_status_check');
        DB::statement('ALTER TABLE payments ALTER COLUMN status DROP DEFAULT');
    }

    private function isPostgres(): bool
    {
        return Schema::getConnection()->getDriverName() === 'pgsql';
    }

    private function dropConstraintIfExists(string $table, string $constraint): void
    {
        DB::statement(sprintf('ALTER TABLE %s DROP CONSTRAINT IF EXISTS %s', $table, $constraint));
    }

    private function replaceCheckConstraint(string $table, string $constraint, string $sql): void
    {
        $this->dropConstraintIfExists($table, $constraint);

        DB::statement(sprintf(
            'ALTER TABLE %s ADD CONSTRAINT %s %s',
            $table,
            $constraint,
            $sql
        ));
    }
};
