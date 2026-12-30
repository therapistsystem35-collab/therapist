<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Booking\Enums\BookingOpenStatus as Status;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Repositories\BookingSettingsRepository;
use App\Domains\Settings\Services\AdminSettingService;
use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;

/**
 * The one place that decides whether a therapist's online booking is open (spec 6.1.1, 15.3.4), and why not.
 * The rules, in order: feature flag (BOOKING_ENABLED), platform pause (admin settings), therapist account
 * active, plan includes online booking, booking switched on, subscription not locked out (the post expiry grace window still counts as
 * open), then the saved locations and hours. Everything is read on every call, never cached in the instance:
 * queue workers live long.
 *
 * The platform pause stops what is new: no booking link step, no code, no submit, no portal booking, no time
 * change, and therapists cannot open their Booking settings. What already exists keeps working: manage links
 * (view, cancel, answer a proposed time), waiting requests, booked appointments, the sweeps and patient messages.
 * With the feature flag off nothing is paused: online booking is gone.
 */
final class BookingOpenState
{
    public function __construct(
        private readonly BookingSettingsRepository $settings,
        private readonly BookingSetupService $setup,
        private readonly AdminSettingService $adminSettings,
        private readonly IBookingRequestRepository $requests,
        private readonly BookingPlanEntitlement $plan,
    ) {}

    /** Why the therapist's booking page is open or closed. The physio Booking settings page shows it. */
    public function status(User $therapist): Status
    {
        return $this->closedBeforeSetup($therapist) ?? $this->setupStatus($this->setup->readiness($therapist));
    }

    /**
     * The settings when the link accepts bookings, null when closed. Saved locations and hours are not
     * looked at: a slot query finds nothing there. Read only: never creates a row.
     */
    public function openSettings(int $therapistId): ?BookingSettings
    {
        if ($this->siteClosed() !== null) {
            return null;
        }

        $settings = $this->settings->findForTherapist($therapistId);

        if ($settings === null || ! $settings->enabled) {
            return null;
        }

        $therapist = User::query()->find($therapistId);

        return $therapist === null || $this->accountClosed($therapist) !== null ? null : $settings;
    }

    /**
     * What a patient is told when the link cannot take bookings ('off', 'paused' or 'unavailable'), or null
     * when it works. A link with hours at one or more offered locations stays open.
     */
    public function closedKind(User $therapist): ?string
    {
        $closed = $this->closedBeforeSetup($therapist);

        if ($closed !== null) {
            return $closed->closedKind();
        }

        $ready = $this->setup->readiness($therapist);
        $status = $this->setupStatus($ready);

        if ($status === Status::NoHours && count($ready['missing']) < $ready['offered']) {
            return null;
        }

        return $status->closedKind();
    }

    /** Online booking paused for every therapist from the admin settings. */
    public function platformPaused(): bool
    {
        return (bool) config('booking.enabled') && ! $this->adminSettings->isOnlineBookingEnabled();
    }

    /** A locked out subscription: the therapist's account is read only, so the portal changes nothing. */
    public function readOnly(int $therapistId): bool
    {
        $therapist = User::query()->find($therapistId);

        return $therapist === null || TherapistSubscriptionGuard::isLockedOut($therapist);
    }

    /**
     * The flood pause on one link (spec 15.2, edge 33): while `booking.link_pause_at` live pending requests
     * wait, the link takes no new patient request. It is a fact about the link, never about a phone, so the
     * landing page can say it up front without telling anyone anything about a number. A verified returning
     * patient or a portal booking adds no pending request and is never paused.
     */
    public function newPatientsPaused(int $therapistId): bool
    {
        return $this->requests->countLivePendingForTherapist($therapistId, CarbonImmutable::now()) >= self::newPatientPauseAt();
    }

    public static function newPatientPauseAt(): int
    {
        return max(1, (int) config('booking.link_pause_at', 30));
    }

    /** Every rule before the saved locations and hours, or null when they all pass. */
    private function closedBeforeSetup(User $therapist): ?Status
    {
        return $this->siteClosed() ?? $this->accountClosed($therapist, checkSwitch: true);
    }

    /** @param array{offered: int, missing: list<string>} $ready */
    private function setupStatus(array $ready): Status
    {
        return match (true) {
            $ready['offered'] === 0 => Status::NoLocation,
            $ready['missing'] !== [] => Status::NoHours,
            default => Status::Live,
        };
    }

    private function siteClosed(): ?Status
    {
        return match (true) {
            ! (bool) config('booking.enabled') => Status::FlagOff,
            $this->platformPaused() => Status::PlatformPaused,
            default => null,
        };
    }

    private function accountClosed(User $therapist, bool $checkSwitch = false): ?Status
    {
        if (! $therapist->is_active) {
            return Status::Inactive;
        }

        if (! $this->plan->allows((int) $therapist->id)) {
            return Status::NotOnPlan;
        }

        if ($checkSwitch) {
            $settings = $this->settings->findForTherapist((int) $therapist->id);

            if ($settings === null || ! $settings->enabled) {
                return Status::SwitchedOff;
            }
        }

        return TherapistSubscriptionGuard::isLockedOut($therapist) ? Status::SubscriptionEnded : null;
    }
}
