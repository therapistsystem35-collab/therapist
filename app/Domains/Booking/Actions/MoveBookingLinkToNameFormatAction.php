<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Models\BookingSlugHistory;
use App\Domains\Booking\Repositories\BookingSettingsRepository;
use App\Domains\Booking\Repositories\BookingSlugRepository;
use App\Domains\Booking\Services\BookingSlugService;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Moves an older link (a random XXXX-XXXX code or a bare name) to the name-and-digits format (HUS-81).
 * The old ending is kept in the history as a redirect, so links already shared keep working and 301 to
 * the new one. Visits are counted per therapist, not per link, so they carry over. A link already in the
 * format is left alone.
 */
final class MoveBookingLinkToNameFormatAction
{
    public function __construct(
        private readonly BookingSettingsRepository $settings,
        private readonly BookingSlugRepository $slugs,
        private readonly BookingSlugService $slugRules,
        private readonly AuditLogService $audit,
    ) {}

    /**
     * @param  int|null  $actorId  the therapist saving, or null when the system does it (command)
     */
    public function execute(BookingSettings $settings, ?int $actorId = null): BookingSettings
    {
        if ($this->slugRules->isCurrentFormat((string) $settings->slug)) {
            return $settings;
        }

        return DB::transaction(function () use ($settings, $actorId): BookingSettings {
            /** @var BookingSettings $locked */
            $locked = BookingSettings::query()->whereKey($settings->getKey())->lockForUpdate()->firstOrFail();

            $oldSlug = (string) $locked->slug;

            if ($this->slugRules->isCurrentFormat($oldSlug)) {
                return $locked;
            }

            $newSlug = $this->slugRules->generateFor(User::query()->findOrFail($locked->therapist_id));

            $this->slugs->addHistory((int) $locked->therapist_id, $oldSlug, BookingSlugHistory::MODE_REDIRECT);
            $this->settings->update($locked, ['slug' => $newSlug]);

            $this->audit->log(
                action: AuditAction::BookingLinkSlugChanged,
                actorId: $actorId,
                oldValues: ['slug' => $oldSlug],
                newValues: ['slug' => $newSlug],
                entityType: 'booking_settings',
                entityId: $locked->id,
                actorType: $actorId !== null ? AuditActorType::Therapist : AuditActorType::System,
                withoutActor: $actorId === null,
            );

            return $locked->refresh();
        });
    }
}
