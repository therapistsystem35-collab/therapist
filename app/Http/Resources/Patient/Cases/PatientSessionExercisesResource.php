<?php

declare(strict_types=1);

namespace App\Http\Resources\Patient\Cases;

use App\Core\Support\DisplayDate;
use App\Core\Support\EncryptedId;
use App\Domains\Sessions\Models\WorkoutSession;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The patient "Session exercises" modal: the session notes and each exercise with its dose, video and
 * attachments (ids only; links come from the document url endpoint).
 *
 * @mixin WorkoutSession
 */
final class PatientSessionExercisesResource extends JsonResource
{
    public function __construct(WorkoutSession $session)
    {
        parent::__construct($session);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var WorkoutSession $session */
        $session = $this->resource;

        return [
            'date' => $session->session_date?->format(DisplayDate::FORMAT) ?? '',
            'dateIso' => $session->session_date?->format('Y-m-d'),
            'notes' => filled($session->notes) ? (string) $session->notes : null,
            'feedback' => filled($session->feedback) ? (string) $session->feedback : null,
            'treatment' => filled($session->treatment) ? (string) $session->treatment : null,
            'exercises' => $session->sessionExercises->map(static function ($row): array {
                $exercise = $row->exercise;
                $video = filled($exercise?->video_url) ? trim((string) $exercise->video_url) : null;

                return [
                    'name' => filled($exercise?->name) ? (string) $exercise->name : null,
                    'sets' => $row->sets,
                    'reps' => $row->reps,
                    'durationSeconds' => $row->duration_seconds,
                    'weight' => $row->weight === null ? null : rtrim(rtrim(number_format((float) $row->weight, 1, '.', ''), '0'), '.'),
                    'equipment' => filled($row->eequipment) ? (string) $row->eequipment : null,
                    'notes' => filled($row->notes) ? (string) $row->notes : null,
                    'videoUrl' => $video,
                    'documents' => ($exercise?->documents ?? collect())->map(static fn ($document): array => [
                        'id' => EncryptedId::encode((int) $document->id),
                        'name' => filled($document->file_name) ? (string) $document->file_name : null,
                        'isImage' => (bool) $document->isImage(),
                    ])->all(),
                ];
            })->all(),
        ];
    }
}
