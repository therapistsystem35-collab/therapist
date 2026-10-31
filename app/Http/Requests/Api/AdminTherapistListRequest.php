<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use App\Domains\Therapists\DTO\FilterTherapistsDTO;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class AdminTherapistListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'nullable', 'string', Rule::in(['all', 'active', 'suspended'])],
            'plan_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'ending_within' => ['sometimes', 'nullable', 'string', Rule::in(['all', 'today', 'week', 'month'])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ];
    }

    public function filters(): FilterTherapistsDTO
    {
        $search = trim((string) $this->query('search', ''));
        $status = trim((string) $this->query('status', ''));
        $endingWithin = trim((string) $this->query('ending_within', ''));
        $planId = $this->query('plan_id');

        return new FilterTherapistsDTO(
            search: $search !== '' ? $search : null,
            status: in_array($status, ['active', 'suspended'], true) ? $status : null,
            planId: is_numeric($planId) ? (int) $planId : null,
            endingWithin: in_array($endingWithin, ['today', 'week', 'month'], true) ? $endingWithin : null,
        );
    }

    public function page(): int
    {
        return max(1, (int) $this->query('page', 1));
    }

    public function perPage(int $default = 10): int
    {
        return max(1, min(50, (int) $this->query('per_page', $default)));
    }
}
