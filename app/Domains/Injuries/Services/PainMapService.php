<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Services;

use App\Domains\Injuries\DTO\SavePainMapData;
use App\Domains\Injuries\Exceptions\PainMapCannotBeSavedException;
use App\Domains\Injuries\Interface\Repositories\IPainPointRepository;
use App\Domains\Injuries\Interface\Services\IPainMapService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Support\CaseMutationGuard;

class PainMapService implements IPainMapService
{
    private const MAX_POINTS = 50;

    private const VALID_SEVERITIES = ['mild', 'moderate', 'severe'];

    public function __construct(
        private readonly IPainPointRepository $repository,
    ) {}

    public function save(SavePainMapData $data): Injury
    {
        // Deliberately not IInjuryService::findForPatient() — that method
        // resolves ownership against auth()->id() internally, which would
        // make this service silently depend on the currently authenticated
        // user instead of the explicit $data->therapistUserId argument.
        // Matches the direct-lookup ownership idiom used by
        // FormEntryService (the current, live convention in this domain).
        $injury = Injury::query()->find($data->injuryId);

        if (
            $injury === null
            || (int) $injury->therapist_id !== $data->therapistUserId
            || (int) $injury->user_id !== $data->patientUserId
        ) {
            throw PainMapCannotBeSavedException::notOwned();
        }

        if (CaseMutationGuard::isClosed($injury)) {
            throw PainMapCannotBeSavedException::closedCase();
        }

        $this->assertValidPoints($data->points);

        $this->repository->replaceForInjury($injury->id, $data->points);

        return $injury->load('painPoints');
    }

    /**
     * @param  array<int, array{x: float, y: float, severity: string}>  $points
     */
    private function assertValidPoints(array $points): void
    {
        if (count($points) > self::MAX_POINTS) {
            throw PainMapCannotBeSavedException::tooManyPoints(self::MAX_POINTS);
        }

        foreach ($points as $point) {
            if (! in_array($point['severity'] ?? null, self::VALID_SEVERITIES, true)) {
                throw PainMapCannotBeSavedException::invalidPoint('Invalid pain point severity.');
            }

            $x = $point['x'] ?? null;
            $y = $point['y'] ?? null;

            if (! is_numeric($x) || (float) $x < 0.0 || (float) $x > 1.0) {
                throw PainMapCannotBeSavedException::invalidPoint('Pain point x must be between 0 and 1.');
            }

            if (! is_numeric($y) || (float) $y < 0.0 || (float) $y > 1.0) {
                throw PainMapCannotBeSavedException::invalidPoint('Pain point y must be between 0 and 1.');
            }
        }
    }
}
