<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\IcfChart;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Requests\IcfChartRules;
use App\Domains\Injuries\Services\PhysioCaseSessionGuard;
use App\Domains\Injuries\Support\IcfItems;
use App\Http\Controllers\Api\Physio\Support\PhysioRecords;
use App\Http\Data\Physio\Cases\CaseIcfData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The case's ICF charts. Same access as the other case data: the therapist's own case to read, an open case to
 * write. Every write answers with the refreshed list (and the prefill sources), which the tab shows as it is.
 */
final class PhysioCaseIcfController
{
    public function __construct(
        private readonly PhysioRecords $records,
        private readonly PhysioCaseSessionGuard $guard,
    ) {}

    public function show(string $patient, string $case): JsonResponse
    {
        return $this->list($this->records->case($patient, $case));
    }

    public function store(Request $request, string $patient, string $case): JsonResponse
    {
        $record = $this->records->openCase($patient, $case);
        $userId = (int) PhysioRecords::therapist()->id;

        $chart = new IcfChart(['injury_id' => $record->id, 'created_by' => $userId]);
        $this->fill($chart, $request, $userId);
        $chart->save();

        return $this->list($record, $chart->id);
    }

    public function update(Request $request, string $patient, string $case, string $chart): JsonResponse
    {
        $record = $this->records->openCase($patient, $case);
        $userId = (int) PhysioRecords::therapist()->id;
        $row = $this->chart($record, $chart);

        $this->fill($row, $request, $userId);
        $row->save();

        return $this->list($record, $row->id);
    }

    public function destroy(string $patient, string $case, string $chart): JsonResponse
    {
        $record = $this->records->openCase($patient, $case);
        $this->chart($record, $chart)->delete();

        return $this->list($record);
    }

    private function fill(IcfChart $chart, Request $request, int $userId): void
    {
        /** @var array<string, mixed> $data */
        $data = $request->validate(IcfChartRules::rules());

        $chart->fill([
            'chart_date' => $data['chart_date'],
            'title' => $this->nullableString($data['title'] ?? null),
            'notes' => $this->nullableString($data['notes'] ?? null),
            'items' => IcfItems::normalize($data['items']),
            'updated_by' => $userId,
        ]);
    }

    private function nullableString(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private function list(Injury $case, ?int $savedId = null): JsonResponse
    {
        return new JsonResponse(['data' => CaseIcfData::forCase($case, $this->guard->isCaseClosed($case), $savedId)]);
    }

    private function chart(Injury $case, string $encrypted): IcfChart
    {
        $row = IcfChart::query()->find(EncryptedId::decode($encrypted));
        abort_if($row === null, 404);
        abort_unless($row->injury_id === (int) $case->id, 404);

        return $row;
    }
}
