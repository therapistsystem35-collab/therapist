<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Repositories\BookingRequestSweepRepository;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Spec 15.4.6 and 18, `PurgeBookingRequestDataJob`: 30 days after a final status that is not an
 * accepted appointment, the name and phone number are removed. The status row and the phone
 * hash stay, for statistics and strikes. An accepted request is never purged: its appointment is real. Booking OTP rows older than 24 hours are deleted.
 *
 * Written through Eloquent (encrypted casts). `updated_at` is left alone on purpose: for statuses
 * without a decision it is the "closed at" time the manage link's 7 day window counts from.
 */
final class PurgeBookingRequestDataAction
{
    public const int RETENTION_DAYS = 30;

    public const int OTP_RETENTION_HOURS = 24;

    private const int BATCH = 500;

    public function __construct(
        private readonly BookingRequestSweepRepository $sweep,
        private readonly IBookingRequestRepository $requests,
        private readonly AuditLogService $audit,
    ) {}

    /**
     * @return array{purged: int, otps_deleted: int}
     */
    public function execute(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $purged = 0;

        foreach ($this->sweep->purgeCandidateIds($now->subDays(self::RETENTION_DAYS), self::BATCH) as $id) {
            $purged += DB::transaction(function () use ($id, $now): int {
                $request = $this->requests->findForUpdate($id);

                if ($request === null || ($request->purged_at !== null && $request->phone_e164 === null) || ! $request->status->isFinal() || $request->status === BookingRequestStatus::Accepted) {
                    return 0;
                }

                $request->timestamps = false;
                $request->forceFill(['full_name' => null, 'booker_name' => null, 'phone_e164' => null, 'purged_at' => $request->purged_at ?? $now->setTimezone((string) config('app.timezone'))]);
                $this->requests->save($request);

                $this->audit->log(
                    action: AuditAction::BookingRequestPurged,
                    newValues: ['status' => $request->status->value],
                    entityType: 'booking_request',
                    entityId: (int) $request->id,
                    actorType: AuditActorType::System,
                    withoutActor: true,
                );

                return 1;
            });
        }

        $otps = $this->sweep->deleteOtpsCreatedBefore($now->subHours(self::OTP_RETENTION_HOURS));

        return ['purged' => $purged, 'otps_deleted' => $otps];
    }
}
