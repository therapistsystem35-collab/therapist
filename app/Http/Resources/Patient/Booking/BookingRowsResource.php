<?php

declare(strict_types=1);

namespace App\Http\Resources\Patient\Booking;

use App\Core\Support\EncryptedId;
use App\Domains\Booking\DTO\ManageLinkView;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Presentation\BookingPortalCopy;
use App\Domains\Booking\Support\BookingPatientDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * "Your bookings", newest first. `forName` is set only when the appointment is for someone other than the viewer.
 *
 * @property list<array{request: BookingRequest, view: ManageLinkView, patientName: ?string, readOnly: bool}> $resource
 */
final class BookingRowsResource extends JsonResource
{
    /**
     * @param  list<array{request: BookingRequest, view: ManageLinkView, patientName: ?string, readOnly: bool}>  $rows
     */
    public function __construct(array $rows, private readonly string $viewerName)
    {
        parent::__construct($rows);
    }

    /**
     * @return array{rows: list<array<string, mixed>>}
     */
    public function toArray(Request $request): array
    {
        $ownName = trim($this->viewerName);

        return [
            'rows' => array_map(static function (array $row) use ($ownName): array {
                $view = $row['view'];
                $name = $view->therapist?->fullName() ?? '';
                $patientName = $row['patientName'];

                return [
                    'requestId' => EncryptedId::encode((int) $row['request']->id),
                    'when' => $view->date !== null && $view->time !== null
                        ? BookingPatientDate::shortDay($view->date).' '.$view->date->format('Y').', '.BookingPatientDate::time($view->time)
                        : null,
                    'forName' => filled($patientName) && trim((string) $patientName) !== $ownName ? (string) $patientName : null,
                    'meta' => ($view->date !== null ? '· ' : '').$name.($view->location !== null ? ' · '.$view->location->name : ''),
                    'state' => $view->state,
                    'statusText' => BookingPortalCopy::statusText($view->state),
                    'insideCutoff' => $view->insideCutoff,
                    'canCancelRequest' => $view->canCancelRequest && ! $row['readOnly'],
                    'canCancelAppointment' => $view->canCancelAppointment && ! $row['readOnly'],
                ];
            }, $this->resource),
        ];
    }
}
