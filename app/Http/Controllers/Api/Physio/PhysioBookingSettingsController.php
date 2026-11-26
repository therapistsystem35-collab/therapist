<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Booking\Actions\CreateBlockAndRejectRequestsAction;
use App\Domains\Booking\Actions\CreateBookingBlockAction;
use App\Domains\Booking\Actions\DeleteBookingBlockAction;
use App\Domains\Booking\Actions\MigrateBookingSlugToCodeAction;
use App\Domains\Booking\Actions\ResetBookingLinkAction;
use App\Domains\Booking\Actions\UnblockBookingPhoneAction;
use App\Domains\Booking\Actions\SaveLocationSettingsAction;
use App\Domains\Booking\Actions\SaveWorkingHoursAction;
use App\Domains\Booking\Actions\UpdateBookingSettingsAction;
use App\Domains\Booking\DTO\CreateBookingBlockData;
use App\Domains\Booking\DTO\UpdateBookingSettingsData;
use App\Domains\Booking\Presentation\BookingSettingsTab;
use App\Domains\Booking\Requests\BookingSettingsRules;
use App\Domains\Booking\Services\BookingBlockImpactService;
use App\Domains\Booking\Services\BookingSetupService;
use App\Domains\Booking\Support\BookingLinkBuilder;
use App\Domains\Booking\Support\BookingQrCode;
use App\Domains\Booking\Support\BookingSource;
use App\Http\Controllers\Api\Physio\Support\PhysioRecords;
use App\Http\Resources\MutationResultResource;
use App\Http\Resources\Physio\Settings\BookingBlockedNumbersResource;
use App\Http\Resources\Physio\Settings\BookingBlockImpactResource;
use App\Http\Resources\Physio\Settings\BookingBlocksResource;
use App\Http\Resources\Physio\Settings\BookingSettingsResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Booking tab of the physio settings (online booking on): the settings with locations and weekly
 * hours, the public link and its QR code, and time off. Before a block is saved the tab previews
 * what it runs into (spec 5.4.2); "Reject all" adds the block and rejects its waiting requests in
 * one transaction. Appointments are never touched by a block.
 */
final class PhysioBookingSettingsController
{
    public function __construct(private readonly BookingSettingsTab $tab) {}

    public function show(): JsonResponse
    {
        return (new BookingSettingsResource($this->tab->for(PhysioRecords::therapist(requireActive: true))))->response();
    }

    public function update(
        Request $request,
        UpdateBookingSettingsAction $settingsAction,
        SaveLocationSettingsAction $locationsAction,
        SaveWorkingHoursAction $hoursAction,
        MigrateBookingSlugToCodeAction $migrateLink,
        BookingSetupService $setup,
    ): JsonResponse {
        $user = PhysioRecords::therapist(requireActive: true);
        $payload = $request->validate(BookingSettingsRules::settings());

        // One transaction: a refused setting (enabling with no hours) must leave the locations and hours as they were.
        DB::transaction(function () use ($user, $payload, $migrateLink, $setup, $locationsAction, $hoursAction, $settingsAction): void {
            // An older link made of a name moves to a random code on the next save. The old one redirects.
            $migrateLink->execute($setup->bootstrap($user), (int) $user->id);

            $locationsAction->execute(array_map(static fn (array $row): array => [
                'location_id' => EncryptedId::decode((string) ($row['id'] ?? '')),
                'offered' => (bool) ($row['offered'] ?? false),
                'capacity' => $row['capacity'] ?? null,
            ], $payload['locations']));

            foreach ($payload['hours'] as $encodedId => $ranges) {
                $hoursAction->execute(EncryptedId::decode((string) $encodedId), is_array($ranges) ? $ranges : []);
            }

            $form = $payload['form'];
            $settingsAction->execute(new UpdateBookingSettingsData(
                enabled: (bool) $form['enabled'],
                newDurationMin: (int) $form['new_duration_min'],
                returningDurationMin: (int) $form['returning_duration_min'],
                bufferMin: (int) $form['buffer_min'],
                minNoticeHours: (int) $form['min_notice_hours'],
                horizonDays: (int) $form['horizon_days'],
                cancelCutoffHours: (int) $form['cancel_cutoff_hours'],
                maxUpcomingBookings: (int) $form['max_upcoming_per_phone'],
                notifyEmail: (bool) $form['notify_email'],
            ));
        });

        return (new BookingSettingsResource($this->tab->for($user)))->response();
    }

    /** Answers the new link: `{url, display}`. */
    public function resetLink(ResetBookingLinkAction $action): JsonResponse
    {
        PhysioRecords::therapist(requireActive: true);

        return MutationResultResource::of($this->tab->link((string) $action->execute()->slug));
    }

    public function storeBlock(Request $request, CreateBookingBlockAction $action): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        $action->execute($this->blockData($request));

        return (new BookingBlocksResource($this->tab->blocks($user)))->response()->setStatusCode(201);
    }

    public function previewBlock(Request $request, BookingBlockImpactService $impact): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);

        return (new BookingBlockImpactResource($impact->preview($user, $this->blockData($request))))->response();
    }

    /** Answers how many waiting requests were rejected: `{rejected}` (201). */
    public function storeBlockAndReject(Request $request, CreateBlockAndRejectRequestsAction $action): JsonResponse
    {
        PhysioRecords::therapist(requireActive: true);
        $result = $action->execute($this->blockData($request));

        return MutationResultResource::of(['rejected' => count($result->rejectedIds)], 201);
    }

    public function destroyBlock(string $block, DeleteBookingBlockAction $action): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        $action->execute(EncryptedId::decode($block));

        return (new BookingBlocksResource($this->tab->blocks($user)))->response();
    }

    /** Removes a number from the therapist's blocklist and answers the list that is left: `{blocked_numbers}`. */
    public function unblockNumber(string $blockedNumber, UnblockBookingPhoneAction $action): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        $action->execute(EncryptedId::decode($blockedNumber));

        return (new BookingBlockedNumbersResource($this->tab->blockedNumbers($user)))->response();
    }

    public function qr(Request $request, BookingSetupService $setup, BookingLinkBuilder $links): StreamedResponse
    {
        $format = (string) $request->query('format', 'png');
        abort_unless(in_array($format, ['png', 'svg'], true), 404);
        // The QR code opens the link with ?src=qr, so scans are counted apart from the other sources (v1.8).
        $url = $links->urlFor((string) $setup->bootstrap(PhysioRecords::therapist(requireActive: true))->slug, BookingSource::QR);
        $body = $format === 'png' ? BookingQrCode::png($url) : BookingQrCode::svg($url);

        return response()->streamDownload(function () use ($body): void {
            echo $body;
        }, 'booking-link.'.$format, [
            'Content-Type' => $format === 'png' ? 'image/png' : 'image/svg+xml',
        ]);
    }

    private function blockData(Request $request): CreateBookingBlockData
    {
        $data = $request->validate(BookingSettingsRules::block());

        return new CreateBookingBlockData(
            kind: (string) $data['kind'],
            startDate: (string) $data['start_date'],
            endDate: ($data['end_date'] ?? '') === '' ? null : (string) $data['end_date'],
            startTime: ($data['start_time'] ?? '') === '' ? null : (string) $data['start_time'],
            endTime: ($data['end_time'] ?? '') === '' ? null : (string) $data['end_time'],
            locationId: empty($data['location_id']) ? null : EncryptedId::decode((string) $data['location_id']),
            label: ($data['label'] ?? '') === '' ? null : (string) $data['label'],
        );
    }
}
