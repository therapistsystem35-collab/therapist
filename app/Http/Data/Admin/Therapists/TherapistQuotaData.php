<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Therapists;

use App\Core\Support\EncryptedId;
use App\Domains\Therapists\DTO\TherapistAdminDetailData;
use App\Domains\Therapists\Models\QuotaLimit;
use App\Domains\Therapists\Support\QuotaLimitRowFormatter;
use App\Http\Resources\NumberedPageMeta;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET /api/admin/therapists/{therapist}/quota: the patient limit and the extra patients an admin added. */
#[MapOutputName(SnakeCaseMapper::class)]
final class TherapistQuotaData extends Data
{
    public function __construct(
        public int $totalPatients,
        public ?int $maxPatients,
        public ?int $planMaxPatients,
        public bool $planMaxPatientsUnlimited,
        public int $extraPatients,
        public string $patientLimitBreakdown,
        public string $remainingPatientsLabel,
        public RowPageData $limits,
    ) {}

    /** @param  LengthAwarePaginator<int, QuotaLimit>  $limits */
    public static function forDetail(TherapistAdminDetailData $detail, LengthAwarePaginator $limits): self
    {
        return new self(
            totalPatients: $detail->totalPatients,
            maxPatients: $detail->maxPatients,
            planMaxPatients: $detail->planMaxPatients,
            planMaxPatientsUnlimited: $detail->planMaxPatientsUnlimited,
            extraPatients: $detail->extraPatients,
            patientLimitBreakdown: $detail->patientLimitBreakdown,
            remainingPatientsLabel: match (true) {
                $detail->planMaxPatientsUnlimited || $detail->maxPatients === -1 => 'Unlimited',
                $detail->maxPatients === null => '—',
                default => number_format(max(0, $detail->maxPatients - $detail->totalPatients)),
            },
            limits: new RowPageData(
                array_map(static function (QuotaLimit $limit): array {
                    $row = QuotaLimitRowFormatter::formatRow($limit);
                    $row['id'] = EncryptedId::encode((int) $row['id']);

                    return $row;
                }, array_values($limits->items())),
                NumberedPageMeta::of($limits),
            ),
        );
    }
}
