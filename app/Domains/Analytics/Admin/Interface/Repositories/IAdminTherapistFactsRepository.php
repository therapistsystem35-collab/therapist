<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Interface\Repositories;

use App\Core\Analytics\DTO\AnalyticsPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;

/**
 * The one place that turns the product definitions into SQL. One row per
 * therapist user, with the subscription and plan facts needed by every metric.
 */
interface IAdminTherapistFactsRepository
{
    /**
     * Base query: users (therapists, not deleted) joined to profile, latest
     * subscription (`es`), latest plan-bearing subscription (`ps`), its plan
     * (`sp`) and its real (paid, non-demo) payments (`rp`).
     */
    public function stateQuery(): Builder;

    /**
     * SQL boolean expressions keyed by flag name, evaluated at $asOf:
     * subscribed, trial, paying, complimentary, in_grace, expiring_7, expiring_8_30, expiring_30.
     *
     * @return array<string, string>
     */
    public function flags(CarbonImmutable $asOf): array;

    /** Applies the period's plan and therapist filters to a stateQuery() builder. */
    public function scopeState(Builder $query, AnalyticsPeriod $period): Builder;

    /** Restricts a fact query to the period's therapist and current-plan filters. */
    public function scopeOwnedFact(Builder $query, string $therapistColumn, AnalyticsPeriod $period): Builder;

    /** Therapist ids whose current plan is $planId (any subscription state). */
    public function currentPlanTherapistIds(int $planId): Builder;

    /**
     * Correlated subquery (use with leftJoinLateral) giving the source
     * (therapist, system, import) of the latest "completed" transition of
     * appointment_schedules.id. appointment_schedules.status_source was
     * removed from the schema, so the status events table is the only record.
     * Appointments without an event (history starts 2026-09-27) have none.
     */
    public function completionSource(): Builder;

    public function planExists(int $planId): bool;

    public function therapistExists(int $therapistId): bool;
}
