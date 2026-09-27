<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

it('has performance indexes for audit_logs created_at and injuries therapist date range', function (): void {
    $indexes = collect(DB::select(
        <<<'SQL'
            SELECT indexname
            FROM pg_indexes
            WHERE schemaname = current_schema()
              AND indexname IN (
                'audit_logs_created_at_index',
                'injuries_therapist_id_status_index',
                'injuries_therapist_id_injury_date_end_date_index',
                'users_role_idx'
              )
            SQL
    ))->pluck('indexname')->all();

    expect($indexes)->toContain('audit_logs_created_at_index')
        ->and($indexes)->toContain('injuries_therapist_id_status_index')
        ->and($indexes)->toContain('injuries_therapist_id_injury_date_end_date_index')
        ->and($indexes)->toContain('users_role_idx');
});
