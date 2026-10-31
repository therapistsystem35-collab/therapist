<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use App\Domains\Users\DTO\UpdateAdminProfileDTO;
use App\Domains\Users\DTO\UpdateAuthenticatedUserProfileDTO;
use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Domains\Users\Support\PhoneNumberRules;
use App\Domains\Users\Support\UserCredentialGuard;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateMeProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('phone')) {
            $this->merge([
                'phone' => app(PhoneE164Normalizer::class)->format((string) $this->input('phone', '')) ?? '',
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $user = $this->user();
        $userId = (int) ($user?->id ?? 0);

        if ($user?->isAdmin()) {
            return [
                'email' => ['required', 'email', 'max:255', UserCredentialGuard::uniqueEmailRule($userId)],
                'phone' => ['required', 'string', 'max:20', UserCredentialGuard::uniquePhoneRule($userId)],
            ];
        }

        return [
            'first_name' => ['required', 'string', 'min:1', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'min:1', 'max:100'],
            'email' => [
                'required',
                'email:rfc',
                'max:255',
                UserCredentialGuard::uniqueEmailRule($userId),
            ],
            'phone' => array_merge(
                PhoneNumberRules::required(),
                [
                    'max:20',
                    UserCredentialGuard::uniquePhoneRule($userId),
                ],
            ),
            'gender' => ['required', 'string', Rule::in(['male', 'female'])],
        ];
    }

    public function toAuthenticatedDto(): UpdateAuthenticatedUserProfileDTO
    {
        return UpdateAuthenticatedUserProfileDTO::fromArray($this->validated());
    }

    public function toAdminDto(): UpdateAdminProfileDTO
    {
        return UpdateAdminProfileDTO::fromArray($this->validated());
    }
}
