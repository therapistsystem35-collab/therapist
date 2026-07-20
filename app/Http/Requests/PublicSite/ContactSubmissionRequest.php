<?php

declare(strict_types=1);

namespace App\Http\Requests\PublicSite;

use App\Domains\Contact\Enums\ContactEnquiryType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ContactSubmissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['bail', 'required', 'string', 'min:2', 'max:120', 'not_regex:/[\x00-\x1F\x7F]/u'],
            'email' => ['bail', 'required', 'string', 'max:254', 'not_regex:/[\x00-\x1F\x7F]/u', 'email:rfc'],
            'phone' => [
                'bail',
                'nullable',
                'string',
                'max:30',
                'not_regex:/[\x00-\x1F\x7F]/u',
                'regex:/\A[0-9+().\-\s]{3,30}\z/u',
            ],
            'enquiry_type' => ['bail', 'required', Rule::enum(ContactEnquiryType::class)],
            'subject' => ['bail', 'required', 'string', 'min:3', 'max:150', 'not_regex:/[\x00-\x1F\x7F]/u'],
            'message' => ['bail', 'required', 'string', 'min:20', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.regex' => 'Enter a phone number using normal international phone formatting.',
            'enquiry_type.enum' => 'Choose a valid enquiry type.',
            'name.not_regex' => 'The name contains unsupported control characters.',
            'email.not_regex' => 'The email address contains unsupported control characters.',
            'phone.not_regex' => 'The phone number contains unsupported control characters.',
            'subject.not_regex' => 'The subject contains unsupported control characters.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => $this->normalizeSingleLine($this->input('name')),
            'email' => $this->normalizeEmail($this->input('email')),
            'phone' => $this->normalizeOptionalSingleLine($this->input('phone')),
            'enquiry_type' => $this->normalizeSingleLine($this->input('enquiry_type')),
            'subject' => $this->normalizeSingleLine($this->input('subject')),
            'message' => $this->normalizeMessage($this->input('message')),
        ]);
    }

    private function normalizeSingleLine(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        return preg_replace('/[ \t]+/u', ' ', trim($value)) ?? trim($value);
    }

    private function normalizeOptionalSingleLine(mixed $value): mixed
    {
        $normalized = $this->normalizeSingleLine($value);

        return $normalized === '' ? null : $normalized;
    }

    private function normalizeEmail(mixed $value): mixed
    {
        $normalized = $this->normalizeSingleLine($value);

        return is_string($normalized) ? mb_strtolower($normalized) : $normalized;
    }

    private function normalizeMessage(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        return trim(str_replace(["\r\n", "\r"], "\n", $value));
    }
}
