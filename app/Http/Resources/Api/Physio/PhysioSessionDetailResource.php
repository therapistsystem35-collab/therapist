<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Sessions\Models\WorkoutSession;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin WorkoutSession */
final class PhysioSessionDetailResource extends JsonResource
{
    /** @param  array{total?: float, count?: int}|null  $paymentSummary */
    public function __construct($resource, private readonly ?array $paymentSummary = null)
    {
        parent::__construct($resource);
    }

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
            'notes' => $session->notes,
            'feedback' => $session->feedback,
            'treatment' => $session->treatment,
            'payment' => [
                'total' => (float) ($this->paymentSummary['total'] ?? 0),
                'count' => (int) ($this->paymentSummary['count'] ?? 0),
            ],
        ];
    }
}
