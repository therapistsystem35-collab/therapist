<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Therapists;

use App\Core\Support\EncryptedId;
use App\Domains\Therapists\DTO\TherapistAdminDetailData;
use App\Domains\Therapists\Models\QuotaLimit;
use App\Domains\Therapists\Support\QuotaLimitRowFormatter;
use App\Http\Resources\NumberedPageMeta;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The quota tab of the admin therapist page: patient limit and the extra limits granted.
 *
 * @mixin TherapistAdminDetailData
 */
final class TherapistQuotaResource extends JsonResource
{
    /**
     * @param  LengthAwarePaginator<int, QuotaLimit>  $limits
     */
    public function __construct(TherapistAdminDetailData $detail, private readonly LengthAwarePaginator $limits)
    {
        parent::__construct($detail);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var TherapistAdminDetailData $detail */
        $detail = $this->resource;

        return [
            'total_patients' => $detail->totalPatients,
            'max_patients' => $detail->maxPatients,
            'plan_max_patients' => $detail->planMaxPatients,
            'plan_max_patients_unlimited' => $detail->planMaxPatientsUnlimited,
            'extra_patients' => $detail->extraPatients,
            'patient_limit_breakdown' => $detail->patientLimitBreakdown,
            'remaining_patients_label' => $this->remainingPatientsLabel($detail),
            'limits' => [
                'data' => array_map(static function (QuotaLimit $limit): array {
                    $row = QuotaLimitRowFormatter::formatRow($limit);
                    $row['id'] = EncryptedId::encode((int) $row['id']);

                    return $row;
                }, $this->limits->items()),
                'meta' => NumberedPageMeta::of($this->limits),
            ],
        ];
    }

    private function remainingPatientsLabel(TherapistAdminDetailData $detail): string
    {
        if ($detail->planMaxPatientsUnlimited || $detail->maxPatients === -1) {
            return 'Unlimited';
        }

        return $detail->maxPatients === null ? '—' : number_format(max(0, $detail->maxPatients - $detail->totalPatients));
    }
}
