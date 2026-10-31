<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use App\Domains\Patients\DTO\Patient\AdminPatientFilterData;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class AdminPatientListRequest extends FormRequest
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
            'therapist_search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'case' => ['sometimes', 'nullable', 'string', Rule::in(['all', 'open', 'closed'])],
            'account' => ['sometimes', 'nullable', 'string', Rule::in(['all', 'active', 'disabled'])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ];
    }

    public function filters(): AdminPatientFilterData
    {
        $search = trim((string) $this->query('search', ''));
        $therapistSearch = trim((string) $this->query('therapist_search', ''));
        $case = trim((string) $this->query('case', ''));
        $account = trim((string) $this->query('account', ''));

        return new AdminPatientFilterData(
            search: $search !== '' ? $search : null,
            therapistSearch: $therapistSearch !== '' ? $therapistSearch : null,
            caseStatusFilter: in_array($case, ['open', 'closed'], true) ? $case : null,
            accountStatusFilter: in_array($account, ['active', 'disabled'], true) ? $account : null,
        );
    }

    public function page(): int
    {
        return max(1, (int) $this->query('page', 1));
    }

    public function perPage(int $default = 25): int
    {
        return max(1, min(50, (int) $this->query('per_page', $default)));
    }
}
