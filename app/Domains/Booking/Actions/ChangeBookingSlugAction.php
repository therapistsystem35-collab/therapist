<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Audit\Services\AuditLogService;
use App\Domains\Booking\Interface\IBookingSettingsRepository;
use App\Domains\Booking\Interface\IBookingSlugRepository;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Models\BookingSlugHistory;
use App\Domains\Booking\Services\BookingSetupService;
use App\Domains\Booking\Services\BookingSlugService;
use App\Domains\Booking\Support\ResolvesBookingTherapist;
use App\Domains\Booking\Support\WritesBookingAudit;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Changes the link ending. The old ending keeps redirecting (spec 5.3.1). A
 * therapist switching back to one of their own redirecting endings reclaims it.
 */
final class ChangeBookingSlugAction
{
    use ResolvesBookingTherapist;
    use WritesBookingAudit;

    public function __construct(
        private readonly IBookingSettingsRepository $settings,
        private readonly IBookingSlugRepository $slugs,
        private readonly BookingSlugService $slugRules,
        private readonly BookingSetupService $setup,
        private readonly AuditLogService $audit,
    ) {}

    public function execute(string $slug): BookingSettings
    {
        $therapist = $this->therapist();
        $slug = strtolower(trim($slug));

        try {
            return DB::transaction(function () use ($therapist, $slug): BookingSettings {
                $this->setup->bootstrap($therapist);

                /** @var BookingSettings $settings */
                $settings = BookingSettings::query()
                    ->where('therapist_id', $therapist->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $oldSlug = (string) $settings->slug;

                $this->slugRules->assertUsable($slug, $therapist->id, $oldSlug);

                $reclaimed = $this->slugRules->reclaimableHistory($slug, $therapist->id);
                if ($reclaimed !== null) {
                    $this->slugs->removeHistory($reclaimed);
                }

                $this->slugs->addHistory($therapist->id, $oldSlug, BookingSlugHistory::MODE_REDIRECT);
                $this->settings->update($settings, ['slug' => $slug]);

                $this->audit(
                    $this->audit,
                    'booking_link.slug_changed',
                    $therapist,
                    'booking_settings',
                    $settings->id,
                    ['slug' => $oldSlug],
                    ['slug' => $slug],
                );

                return $settings->refresh();
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'slug' => 'That link was just taken by someone else. Please choose a different ending.',
            ]);
        }
    }
}
