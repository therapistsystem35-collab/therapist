<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use App\Domains\Patients\DTO\Patient\PhysioPatientListFilterData;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class PhysioPatientListRequest extends FormRequest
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
            'q' => ['sometimes', 'nullable', 'string', 'max:255'],
            'case' => ['sometimes', 'nullable', 'string', Rule::in(['all', 'open', 'closed'])],
            'account' => ['sometimes', 'nullable', 'string', Rule::in(['all', 'active', 'not_activated'])],
            'practice' => ['sometimes', 'nullable', 'string', Rule::in(['all', 'clinic', 'private', 'both'])],
            'cursor' => ['sometimes', 'nullable', 'string'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'with_total' => ['sometimes', 'boolean'],
        ];
    }

    public function filters(): PhysioPatientListFilterData
    {
        $search = trim((string) ($this->query('search', $this->query('q', ''))));
        if (mb_strlen($search) < 2) {
            $search = '';
        }

        return new PhysioPatientListFilterData(
            search: $search !== '' ? $search : null,
            caseStatusFilter: $this->choice('case', ['open', 'closed']),
            accountStatusFilter: $this->choice('account', ['active', 'not_activated']),
            practiceTypeFilter: $this->choice('practice', ['clinic', 'private', 'both']),
        );
    }

    public function perPage(int $default = 20): int
    {
        return max(1, min(50, (int) $this->query('per_page', $default)));
    }

    public function cursor(): ?string
    {
        $cursor = trim((string) $this->query('cursor', ''));

        return $cursor !== '' ? $cursor : null;
    }

    public function wantsTotal(): bool
    {
        if ($this->exists('with_total')) {
            return $this->boolean('with_total');
        }

        // First page (no cursor): include total. Cursor pages skip the count query.
        return $this->cursor() === null;
    }

    /**
     * @param  list<string>  $allowed
     */
    private function choice(string $key, array $allowed): ?string
    {
        $normalized = trim((string) $this->query($key, ''));

        if ($normalized === '' || $normalized === 'all' || ! in_array($normalized, $allowed, true)) {
            return null;
        }

        return $normalized;
    }
}
