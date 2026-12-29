<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Booking\Actions\CreateBlockAndRejectRequestsAction;
use App\Domains\Booking\Actions\CreateBookingBlockAction;
use App\Domains\Booking\Actions\DeleteBookingBlockAction;
use App\Domains\Booking\Actions\MoveBookingLinkToNameFormatAction;
use App\Domains\Booking\Actions\SaveLocationSettingsAction;
use App\Domains\Booking\Actions\SaveWorkingHoursAction;
use App\Domains\Booking\Actions\UpdateBookingSettingsAction;
use App\Domains\Booking\DTO\CreateBookingBlockData;
use App\Domains\Booking\DTO\UpdateBookingSettingsData;
use App\Domains\Booking\Models\BookingBlock;
use App\Domains\Booking\Models\BookingLocationSettings;
use App\Domains\Booking\Presentation\BookingSettingsTab;
use App\Domains\Booking\Requests\BookingSettingsRules;
use App\Domains\Booking\Services\BookingBlockImpactService;
use App\Domains\Booking\Services\BookingSetupService;
use App\Domains\Booking\Support\BookingLinkBuilder;
use App\Domains\Booking\Support\BookingQrCode;
use App\Domains\Users\Models\User;
use App\Http\Controllers\Api\Physio\Support\PhysioRecords;
use App\Http\Data\Physio\Settings\BookingBlockData;
use App\Http\Data\Physio\Settings\BookingBlockImpactData;
use App\Http\Data\Physio\Settings\BookingBlocksData;
use App\Http\Data\Physio\Settings\BookingSettingsData;
use App\Http\Resources\MutationResultResource;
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
        return new JsonResponse(['data' => BookingSettingsData::forTab($this->tab->for(PhysioRecords::therapist(requireActive: true)))]);
    }

    public function update(
        Request $request,
        UpdateBookingSettingsAction $settingsAction,
        SaveLocationSettingsAction $locationsAction,
        SaveWorkingHoursAction $hoursAction,
        MoveBookingLinkToNameFormatAction $migrateLink,
        BookingSetupService $setup,
    ): JsonResponse {
        $user = PhysioRecords::therapist(requireActive: true);
        $payload = $request->validate(BookingSettingsRules::settings());

        // One transaction: a refused setting (enabling with no hours) must leave the locations and hours as they were.
        DB::transaction(function () use ($user, $payload, $migrateLink, $setup, $locationsAction, $hoursAction, $settingsAction): void {
            // An older link (XXXX-XXXX code or a bare name) moves to the name and digits format on the next save. The old one redirects.
            $migrateLink->execute($setup->bootstrap($user), (int) $user->id);

            $locationsAction->execute(array_map(static fn (array $row): array => [
                'location_id' => EncryptedId::decode((string) ($row['id'] ?? '')),
                'offered' => (bool) ($row['offered'] ?? false),
                'capacity' => $row['capacity'] ?? null,
                // Sent by the tab for every location; a value left out keeps what is saved.
                ...array_intersect_key($row, array_flip(BookingLocationSettings::OVERRIDES)),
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
                maxPatientChanges: isset($form['max_patient_changes']) ? (int) $form['max_patient_changes'] : null,
            ));
        });

        return new JsonResponse(['data' => BookingSettingsData::forTab($this->tab->for($user))]);
    }

    public function storeBlock(Request $request, CreateBookingBlockAction $action): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        $action->execute($this->blockData($request));

        return $this->blocks($user, 201);
    }

    public function previewBlock(Request $request, BookingBlockImpactService $impact): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);

        return new JsonResponse(['data' => BookingBlockImpactData::forPreview($impact->preview($user, $this->blockData($request)))]);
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

        return $this->blocks($user);
    }

    public function qr(Request $request, BookingSetupService $setup, BookingLinkBuilder $links): StreamedResponse
    {
        $format = (string) $request->query('format', 'png');
        abort_unless(in_array($format, ['png', 'svg'], true), 404);
        $url = $links->url((string) $setup->bootstrap(PhysioRecords::therapist(requireActive: true))->slug);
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

    /** The upcoming time-off blocks, after one is added (201) or removed. */
    private function blocks(User $user, int $status = 200): JsonResponse
    {
        return new JsonResponse(['data' => new BookingBlocksData($this->tab->blocks($user)->map(static fn (BookingBlock $block): BookingBlockData => BookingBlockData::forBlock($block))->values()->all())], $status);
    }
}
