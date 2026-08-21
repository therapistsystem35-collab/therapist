<?php

declare(strict_types=1);

namespace App\Http\Requests\PublicSite;

use App\Domains\WaitingList\Models\WaitingListEntry;
use App\Domains\WaitingList\Support\WaitingListVisibility;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class JoinWaitingListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return WaitingListVisibility::isOpen();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $nameMax = (int) config('waiting_list.limits.full_name_max', 120);
        $phoneMax = (int) config('waiting_list.limits.phone_max', 30);
        $emailMax = (int) config('waiting_list.limits.email_max', 254);

        return [
            'full_name' => [
                'bail',
                'required',
                'string',
                'min:2',
                'max:'.$nameMax,
                'not_regex:/[\x00-\x1F\x7F]/u',
            ],
            'phone' => [
                'bail',
                'required',
                'string',
                'max:'.$phoneMax,
                'not_regex:/[\x00-\x1F\x7F]/u',
                'regex:/\A[0-9+().\-\s]{3,'.$phoneMax.'}\z/u',
            ],
            'email' => [
                'bail',
                'nullable',
                'string',
                'max:'.$emailMax,
                'not_regex:/[\x00-\x1F\x7F]/u',
                'email:rfc',
                Rule::unique('waiting_list_entries', 'email'),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $nameMax = (int) config('waiting_list.limits.full_name_max', 120);
        $phoneMax = (int) config('waiting_list.limits.phone_max', 30);
        $emailMax = (int) config('waiting_list.limits.email_max', 254);

        return [
            'full_name.required' => 'Enter your full name.',
            'full_name.min' => 'Full name must be at least 2 characters.',
            'full_name.max' => "Full name must be at most {$nameMax} characters.",
            'phone.required' => 'Enter your phone number.',
            'phone.max' => "Phone must be at most {$phoneMax} characters.",
            'phone.regex' => 'Enter a phone number using normal international phone formatting.',
            'email.max' => "Email must be at most {$emailMax} characters.",
            'email.email' => 'Enter a valid email address, or leave it blank.',
            'email.unique' => 'This email is already on the waiting list.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'full_name' => 'full name',
            'phone' => 'phone',
            'email' => 'email',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $phone = (string) $this->input('phone', '');
            $digits = preg_replace('/\D+/', '', $phone) ?? '';

            if ($digits !== '' && WaitingListEntry::query()->where('phone_digits', $digits)->exists()) {
                $validator->errors()->add('phone', 'This phone number is already on the waiting list.');
            }

            $ip = $this->ip();
            if (is_string($ip) && $ip !== '' && WaitingListEntry::query()->where('ip_address', $ip)->exists()) {
                $validator->errors()->add(
                    'full_name',
                    'A waiting-list request from this network has already been submitted.',
                );
            }
        });
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'full_name' => $this->normalizeSingleLine($this->input('full_name')),
            'phone' => $this->normalizeSingleLine($this->input('phone')),
            'email' => $this->normalizeOptionalEmail($this->input('email')),
        ]);
    }

    private function normalizeSingleLine(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        return preg_replace('/[ \t]+/u', ' ', trim($value)) ?? trim($value);
    }

    private function normalizeOptionalEmail(mixed $value): mixed
    {
        $normalized = $this->normalizeSingleLine($value);

        if (! is_string($normalized) || $normalized === '') {
            return null;
        }

        return mb_strtolower($normalized);
    }
}
