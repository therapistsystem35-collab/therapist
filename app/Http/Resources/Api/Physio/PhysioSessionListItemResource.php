<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Sessions\Models\WorkoutSession;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin WorkoutSession */
final class PhysioSessionListItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var WorkoutSession $session */
        $session = $this->resource;

        return [
            'id' => EncryptedId::encode((int) $session->id),
            'session_date' => $session->session_date?->format('Y-m-d') ?? (string) $session->session_date,
            'duration_minutes' => $session->duration_minutes !== null ? (int) $session->duration_minutes : null,
            'pain_level_before' => $session->pain_level_before !== null ? (int) $session->pain_level_before : null,
            'pain_level_after' => $session->pain_level_after !== null ? (int) $session->pain_level_after : null,
            'progression_evaluation' => $session->progression_evaluation,
            'case_ordinal' => isset($session->case_ordinal) ? (int) $session->case_ordinal : null,
        ];
    }
}
