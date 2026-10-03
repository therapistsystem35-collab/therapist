<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who acted, as a kind rather than an id (spec 16.9.2, decision 10).
 *
 * `audit_logs.user_id` is nullable and already means "no users row behind this",
 * which conflates system actions with patient actions — and the System Activity
 * page buckets a null actor as "system". Booking needs patient actions to be
 * distinguishable (spec rule 2.7), so the kind is recorded alongside the id.
 *
 * Nullable with no default: every existing row stays null, and
 * AuditLogService::log() takes an optional parameter so existing callers are
 * untouched. Mirrors `appointment_status_events.actor_id` + `source`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('audit_logs', 'actor_type')) {
            return;
        }

        Schema::table('audit_logs', function (Blueprint $table): void {
            $table->string('actor_type', 20)->nullable()->after('user_id');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('audit_logs', 'actor_type')) {
            return;
        }

        Schema::table('audit_logs', function (Blueprint $table): void {
            $table->dropColumn('actor_type');
        });
    }
};
