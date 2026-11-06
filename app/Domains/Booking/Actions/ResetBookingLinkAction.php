<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Audit\Services\AuditLogService;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Models\BookingSlugHistory;
use App\Domains\Booking\Repositories\BookingSettingsRepository;
use App\Domains\Booking\Repositories\BookingSlugRepository;
use App\Domains\Booking\Services\BookingSetupService;
use App\Domains\Booking\Services\BookingSlugService;
use App\Domains\Booking\Support\ResolvesBookingTherapist;
use App\Domains\Booking\Support\WritesBookingAudit;
use Illuminate\Support\Facades\DB;

/**
 * Replaces the link with a new random code and kills every old ending, redirects
 * included (spec 5.3.2). Used when a link is abused.
 */
final class ResetBookingLinkAction
{
    use ResolvesBookingTherapist;
    use WritesBookingAudit;

    public function __construct(
        private readonly BookingSettingsRepository $settings,
        private readonly BookingSlugRepository $slugs,
        private readonly BookingSlugService $slugRules,
        private readonly BookingSetupService $setup,
        private readonly AuditLogService $audit,
    ) {}

    public function execute(): BookingSettings
    {
        $therapist = $this->therapist();

        return DB::transaction(function () use ($therapist): BookingSettings {
            $this->setup->bootstrap($therapist);

            /** @var BookingSettings $settings */
            $settings = BookingSettings::query()
                ->where('therapist_id', $therapist->id)
                ->lockForUpdate()
                ->firstOrFail();

            $oldSlug = (string) $settings->slug;
            $newSlug = $this->slugRules->generateCode();

            $this->slugs->markAllHistoryDead($therapist->id);
            $this->slugs->addHistory($therapist->id, $oldSlug, BookingSlugHistory::MODE_DEAD);
            $this->settings->update($settings, ['slug' => $newSlug]);

            $this->audit(
                $this->audit,
                'booking_link.reset',
                $therapist,
                'booking_settings',
                $settings->id,
                ['slug' => $oldSlug],
                ['slug' => $newSlug],
            );

            return $settings->refresh();
        });
    }
}
