<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Actions;

use App\Domains\Injuries\Interface\Services\IInjuryService;
use App\Domains\Injuries\Models\Injury;
use Illuminate\Support\Facades\Log;

class CloseCaseAction
{
    public function __construct(
        private readonly IInjuryService $injuryService,
    ) {}

    public function execute(Injury $injury): Injury
    {
        $closed = $this->injuryService->closeCase($injury);

        Log::info('Case: closed', [
            'injury_id' => (int) $closed->id,
            'user_id' => (int) $closed->user_id,
            'therapist_id' => (int) $closed->therapist_id,
            'closed_by' => auth()->id(),
        ]);

        return $closed;
    }
}
