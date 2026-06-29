<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Actions;

use App\Domains\Injuries\DTO\CreateCaseData;
use App\Domains\Injuries\Interface\Services\IInjuryService;
use App\Domains\Injuries\Models\Injury;
use Illuminate\Support\Facades\Log;

class CreateCaseAction
{
    public function __construct(
        private readonly IInjuryService $injuryService,
    ) {}

    public function execute(CreateCaseData $data): Injury
    {
        $injury = $this->injuryService->createForPatient($data);

        Log::info('Case: opened', [
            'injury_id' => (int) $injury->id,
            'user_id' => (int) $injury->user_id,
            'therapist_id' => (int) $injury->therapist_id,
            'created_by' => auth()->id(),
        ]);

        return $injury;
    }
}
