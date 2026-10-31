<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use App\Domains\Injuries\DTO\CreateCaseData;
use App\Domains\Injuries\Support\CaseBodyAreas;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StorePhysioCaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isPhysioTherapist() === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'body_area' => ['required', 'string', 'max:100', Rule::in(CaseBodyAreas::values())],
            'injury_type' => ['nullable', 'string', 'max:255'],
            'severity' => ['nullable', 'in:mild,moderate,severe'],
            'cause' => ['nullable', 'string', 'max:255'],
            'injury_date' => ['required', 'date', 'before_or_equal:today'],
            'diagnose' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function toDto(int $patientUserId, int $therapistUserId): CreateCaseData
    {
        $validated = $this->validated();

        return new CreateCaseData(
            patientUserId: $patientUserId,
            therapistUserId: $therapistUserId,
            title: trim((string) $validated['title']),
            diagnose: $this->nullableTrim($validated['diagnose'] ?? null),
            injuryType: $this->nullableTrim($validated['injury_type'] ?? null),
            bodyArea: $this->nullableTrim($validated['body_area'] ?? null),
            severity: $this->nullableTrim($validated['severity'] ?? null),
            cause: $this->nullableTrim($validated['cause'] ?? null),
            injuryDate: $this->nullableTrim($validated['injury_date'] ?? null),
            notes: $this->nullableTrim($validated['notes'] ?? null),
            status: 'active',
        );
    }

    private function nullableTrim(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
