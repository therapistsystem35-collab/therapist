<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Literal copies of the note texts written by the app before `source` existed.
    // They are frozen here on purpose: a migration must not follow later constant changes.
    private const AUTO_GRACE_NOTES = 'Auto grace: subscription expiry approaching (scheduled job)';

    private const REFERRAL_GIFT_NOTES_PREFIX = 'Referral gift: ';

    private const CANCELLATION_GRACE_NOTES = 'Cancellation grace period — 7 days to renew or subscribe';

    private const AUTO_GRACE_INDEX = 'add_validity_days_auto_grace_once_unique';

    public function up(): void
    {
        Schema::table('add_validity_days', function (Blueprint $table): void {
            if (! Schema::hasColumn('add_validity_days', 'source')) {
                $table->string('source', 32)->default('manual')->after('notes');
            }

            if (! Schema::hasColumn('add_validity_days', 'subscription_id')) {
                $table->foreignId('subscription_id')
                    ->nullable()
                    ->after('therapist_profile_id')
                    ->constrained('subscriptions')
                    ->nullOnDelete();
            }
        });

        // Backfill first, then build the index: the backfill never leaves two rows on one key.
        $this->backfill();

        DB::statement(
            'CREATE UNIQUE INDEX IF NOT EXISTS '.self::AUTO_GRACE_INDEX
            .' ON add_validity_days (therapist_id, subscription_id) WHERE source = \'auto_grace\''
        );
    }

    /**
     * Idempotent, additive backfill. Only touches the new `source` / `subscription_id`
     * columns; never deletes rows and never changes end dates, subscriptions or notifications.
     *
     * @return array{auto_grace: int, referral_gift: int, cancellation_grace: int, keyed: int, duplicates_left_unkeyed: int, no_plan_subscription: int}
     */
    public function backfill(): array
    {
        $autoGrace = DB::affectingStatement(
            "UPDATE add_validity_days SET source = 'auto_grace' WHERE source = 'manual' AND notes = ?",
            [self::AUTO_GRACE_NOTES],
        );

        $referralGift = DB::affectingStatement(
            "UPDATE add_validity_days SET source = 'referral_gift' WHERE source = 'manual' AND notes LIKE ?",
            [self::REFERRAL_GIFT_NOTES_PREFIX.'%'],
        );

        $cancellationGrace = DB::affectingStatement(
            "UPDATE add_validity_days SET source = 'cancellation_grace' WHERE source = 'manual' AND notes = ?",
            [self::CANCELLATION_GRACE_NOTES],
        );

        // Auto grace rows are tied to the latest plan subscription that existed when they were written.
        // Looped therapists have several grace rows on the same subscription: only the earliest row
        // per (therapist, subscription) receives the key, the rest stay NULL (NULLs are distinct in
        // the unique index). Rows already keyed are respected, so a re-run never collides. No row is deleted.
        $keyed = DB::affectingStatement(<<<'SQL'
            WITH candidates AS (
                SELECT
                    avd.id,
                    avd.therapist_id,
                    (
                        SELECT s.id
                        FROM subscriptions AS s
                        WHERE s.therapist_id = avd.therapist_id
                          AND s.plan_id IS NOT NULL
                          AND s.created_at <= avd.created_at
                        ORDER BY s.created_at DESC, s.id DESC
                        LIMIT 1
                    ) AS plan_subscription_id
                FROM add_validity_days AS avd
                WHERE avd.source = 'auto_grace'
                  AND avd.subscription_id IS NULL
            ),
            ranked AS (
                SELECT
                    id,
                    therapist_id,
                    plan_subscription_id,
                    ROW_NUMBER() OVER (PARTITION BY therapist_id, plan_subscription_id ORDER BY id) AS position
                FROM candidates
                WHERE plan_subscription_id IS NOT NULL
            )
            UPDATE add_validity_days AS avd
            SET subscription_id = ranked.plan_subscription_id
            FROM ranked
            WHERE avd.id = ranked.id
              AND ranked.position = 1
              AND NOT EXISTS (
                  SELECT 1
                  FROM add_validity_days AS keyed
                  WHERE keyed.source = 'auto_grace'
                    AND keyed.therapist_id = ranked.therapist_id
                    AND keyed.subscription_id = ranked.plan_subscription_id
              )
            SQL);

        $unkeyed = DB::selectOne(<<<'SQL'
            SELECT
                COUNT(*) FILTER (WHERE has_plan) AS duplicates,
                COUNT(*) FILTER (WHERE NOT has_plan) AS without_plan
            FROM (
                SELECT EXISTS (
                    SELECT 1
                    FROM subscriptions AS s
                    WHERE s.therapist_id = avd.therapist_id
                      AND s.plan_id IS NOT NULL
                      AND s.created_at <= avd.created_at
                ) AS has_plan
                FROM add_validity_days AS avd
                WHERE avd.source = 'auto_grace'
                  AND avd.subscription_id IS NULL
            ) AS unkeyed_rows
            SQL);

        $counts = [
            'auto_grace' => $autoGrace,
            'referral_gift' => $referralGift,
            'cancellation_grace' => $cancellationGrace,
            'keyed' => $keyed,
            'duplicates_left_unkeyed' => (int) $unkeyed->duplicates,
            'no_plan_subscription' => (int) $unkeyed->without_plan,
        ];

        Log::info('add_validity_days backfill', $counts);

        return $counts;
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS '.self::AUTO_GRACE_INDEX);

        Schema::table('add_validity_days', function (Blueprint $table): void {
            if (Schema::hasColumn('add_validity_days', 'subscription_id')) {
                $table->dropConstrainedForeignId('subscription_id');
            }

            if (Schema::hasColumn('add_validity_days', 'source')) {
                $table->dropColumn('source');
            }
        });
    }
};
