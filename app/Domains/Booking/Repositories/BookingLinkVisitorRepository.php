<?php

declare(strict_types=1);

namespace App\Domains\Booking\Repositories;

use App\Domains\Booking\Interface\IBookingLinkVisitorRepository;
use App\Domains\Booking\Support\BookingSource;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class BookingLinkVisitorRepository implements IBookingLinkVisitorRepository
{
    public function insertIfNew(int $therapistId, string $month, string $visitorHash, ?string $fallbackHash, string $src, CarbonImmutable $now): int
    {
        $stamp = $this->stamp($now);

        // insertOrIgnore is INSERT ... ON CONFLICT DO NOTHING with no target: both unique keys count.
        return DB::table('booking_link_visitors')->insertOrIgnore([
            'therapist_id' => $therapistId,
            'month' => $month,
            'visitor_hash' => $visitorHash,
            'fallback_hash' => $fallbackHash,
            'src' => $src,
            'views' => 1,
            'first_seen_at' => $stamp,
            'last_seen_at' => $stamp,
        ]);
    }

    public function touch(int $therapistId, string $month, string $visitorHash, ?string $fallbackHash, CarbonImmutable $now): void
    {
        DB::table('booking_link_visitors')
            ->where('therapist_id', $therapistId)
            ->where('month', $month)
            ->where(function (Builder $q) use ($visitorHash, $fallbackHash): void {
                $q->where('visitor_hash', $visitorHash);

                if ($fallbackHash !== null) {
                    $q->orWhere(fn (Builder $f) => $f->whereNotNull('fallback_hash')->where('fallback_hash', $fallbackHash));
                }
            })
            ->update(['views' => DB::raw('views + 1'), 'last_seen_at' => $this->stamp($now)]);
    }

    public function countForMonth(int $therapistId, string $month): int
    {
        return DB::table('booking_link_visitors')->where('therapist_id', $therapistId)->where('month', $month)->count();
    }

    public function countBySource(int $therapistId, string $month): array
    {
        $rows = DB::table('booking_link_visitors')
            ->where('therapist_id', $therapistId)
            ->where('month', $month)
            ->groupBy('src')
            ->selectRaw('src, COUNT(*) AS total')
            ->pluck('total', 'src');

        $folded = [];

        foreach ($rows as $stored => $total) {
            $bucket = BookingSource::bucket((string) $stored);
            $folded[$bucket] = ($folded[$bucket] ?? 0) + (int) $total;
        }

        $counts = [];

        foreach (BookingSource::DISPLAY as $bucket) {
            if (($folded[$bucket] ?? 0) > 0) {
                $counts[$bucket] = $folded[$bucket];
            }
        }

        return $counts;
    }

    public function countConverted(int $therapistId, string $month, CarbonImmutable $from, CarbonImmutable $to): int
    {
        $zone = (string) config('app.timezone');

        return DB::table('booking_link_visitors as v')
            ->where('v.therapist_id', $therapistId)
            ->where('v.month', $month)
            ->whereExists(function (Builder $q) use ($from, $to, $zone): void {
                $q->selectRaw('1')
                    ->from('booking_requests as r')
                    ->whereColumn('r.therapist_id', 'v.therapist_id')
                    ->where('r.source', 'public_link')
                    ->where('r.created_at', '>=', $from->setTimezone($zone))
                    ->where('r.created_at', '<', $to->setTimezone($zone))
                    ->whereNotNull('r.visitor_hash')
                    ->where(function (Builder $m): void {
                        $m->whereColumn('r.visitor_hash', 'v.visitor_hash')
                            ->orWhereColumn('r.visitor_hash', 'v.fallback_hash');
                    });
            })
            ->count();
    }

    /** Naive timestamps are stored in the app zone, like the rest of the booking tables. */
    private function stamp(CarbonImmutable $now): string
    {
        return $now->setTimezone((string) config('app.timezone'))->format('Y-m-d H:i:s');
    }
}
