<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Repositories;

use App\Core\Analytics\DTO\AnalyticsPeriod;
use App\Domains\Analytics\Admin\Support\AdminAnalyticsDefinitions;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class AdminSubscriptionAnalyticsRepository
{
    public function __construct(
        private readonly AdminTherapistFactsRepository $facts,
    ) {}

    /** Therapists with a subscription cancelled inside the window. */
    public function cancelledCount(AnalyticsPeriod $period, bool $previous = false): int
    {
        $query = DB::table('subscriptions')
            ->where('subscriptions.status', 'cancelled')
            ->whereRaw('COALESCE(subscriptions.cancelled_at, subscriptions.updated_at) >= ?', [$previous ? $period->storagePreviousFrom() : $period->storageFrom()])
            ->whereRaw('COALESCE(subscriptions.cancelled_at, subscriptions.updated_at) < ?', [$previous ? $period->storagePreviousTo() : $period->storageTo()]);

        return (int) $this->facts->scopeOwnedFact($query, 'subscriptions.therapist_id', $period)
            ->distinct()
            ->count('subscriptions.therapist_id');
    }

    /**
     * Paid revenue per currency; payers = distinct therapists who paid in the window.
     *
     * @return list<array{currency: string, amount: float, payers: int}>
     */
    public function revenue(AnalyticsPeriod $period, bool $previous = false): array
    {
        $query = DB::table('payments')
            ->join('subscriptions', 'subscriptions.id', '=', 'payments.subscription_id')
            ->where('payments.status', 'paid')
            ->where(static fn ($query) => self::excludeDemo($query))
            ->whereNotNull('payments.paid_at')
            ->where('payments.paid_at', '>=', $previous ? $period->storagePreviousFrom() : $period->storageFrom())
            ->where('payments.paid_at', '<', $previous ? $period->storagePreviousTo() : $period->storageTo());

        return $this->facts->scopeOwnedFact($query, 'subscriptions.therapist_id', $period)
            ->groupBy('payments.currency')
            ->orderBy('payments.currency')
            ->selectRaw('UPPER(payments.currency) AS currency, SUM(payments.amount) AS amount, COUNT(DISTINCT subscriptions.therapist_id) AS payers')
            ->get()
            ->map(static fn (object $row): array => [
                'currency' => (string) $row->currency,
                'amount' => (float) $row->amount,
                'payers' => (int) $row->payers,
            ])
            ->all();
    }

    /** @return list<array{currency: string, amount: float}> */
    public function refunds(AnalyticsPeriod $period, bool $previous = false): array
    {
        $query = DB::table('payments')
            ->join('subscriptions', 'subscriptions.id', '=', 'payments.subscription_id')
            ->where('payments.status', 'refunded')
            ->where(static fn ($query) => self::excludeDemo($query))
            ->where('payments.updated_at', '>=', $previous ? $period->storagePreviousFrom() : $period->storageFrom())
            ->where('payments.updated_at', '<', $previous ? $period->storagePreviousTo() : $period->storageTo());

        return $this->facts->scopeOwnedFact($query, 'subscriptions.therapist_id', $period)
            ->groupBy('payments.currency')
            ->orderBy('payments.currency')
            ->selectRaw('UPPER(payments.currency) AS currency, SUM(payments.amount) AS amount')
            ->get()
            ->map(static fn (object $row): array => ['currency' => (string) $row->currency, 'amount' => (float) $row->amount])
            ->all();
    }

    /** Same demo exclusion as the paying definition (AdminTherapistFactsRepository::stateQuery). */
    private static function excludeDemo(Builder $query): void
    {
        $query->whereNull('payments.payment_provider')
            ->orWhere('payments.payment_provider', '!=', AdminAnalyticsDefinitions::DEMO_PAYMENT_PROVIDER);
    }
}
