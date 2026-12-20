<?php

declare(strict_types=1);

namespace App\Http\Requests\PublicSite;

use App\Domains\PublicIntake\Submissions\Enums\ContactEnquiryType;
use App\Support\Localization\PublicLocale;
use App\Support\Localization\PublicTranslator;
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
            'enquiry_type' => ['bail', 'required', Rule::in(array_keys(ContactEnquiryType::publicOptions()))],
            'subject' => ['bail', 'required', 'string', 'min:3', 'max:150', 'not_regex:/[\x00-\x1F\x7F]/u'],
            'message' => ['bail', 'required', 'string', 'min:20', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $locale = PublicLocale::normalize((string) $this->route('locale'));

        return [
            'name.required' => PublicTranslator::trans('marketing.contact.validation_name_required', locale: $locale),
            'name.min' => PublicTranslator::trans('marketing.contact.validation_name_min', ['min' => 2], $locale),
            'name.max' => PublicTranslator::trans('marketing.contact.validation_name_max', ['max' => 120], $locale),
            'name.not_regex' => PublicTranslator::trans('marketing.contact.validation_name_not_regex', locale: $locale),
            'email.required' => PublicTranslator::trans('marketing.contact.validation_email_required', locale: $locale),
            'email.email' => PublicTranslator::trans('marketing.contact.validation_email_email', locale: $locale),
            'email.max' => PublicTranslator::trans('marketing.contact.validation_email_max', ['max' => 254], $locale),
            'email.not_regex' => PublicTranslator::trans('marketing.contact.validation_email_not_regex', locale: $locale),
            'phone.max' => PublicTranslator::trans('marketing.contact.validation_phone_max', ['max' => 30], $locale),
            'phone.regex' => PublicTranslator::trans('marketing.contact.validation_phone_regex', locale: $locale),
            'phone.not_regex' => PublicTranslator::trans('marketing.contact.validation_phone_not_regex', locale: $locale),
            'enquiry_type.required' => PublicTranslator::trans('marketing.contact.validation_enquiry_type_required', locale: $locale),
            'enquiry_type.in' => PublicTranslator::trans('marketing.contact.validation_enquiry_type_enum', locale: $locale),
            'subject.required' => PublicTranslator::trans('marketing.contact.validation_subject_required', locale: $locale),
            'subject.min' => PublicTranslator::trans('marketing.contact.validation_subject_min', ['min' => 3], $locale),
            'subject.max' => PublicTranslator::trans('marketing.contact.validation_subject_max', ['max' => 150], $locale),
            'subject.not_regex' => PublicTranslator::trans('marketing.contact.validation_subject_not_regex', locale: $locale),
            'message.required' => PublicTranslator::trans('marketing.contact.validation_message_required', locale: $locale),
            'message.min' => PublicTranslator::trans('marketing.contact.validation_message_min', ['min' => 20], $locale),
            'message.max' => PublicTranslator::trans('marketing.contact.validation_message_max', ['max' => 5000], $locale),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $locale = PublicLocale::normalize((string) $this->route('locale'));

        return [
            'name' => PublicTranslator::trans('marketing.contact.attribute_name', locale: $locale),
            'email' => PublicTranslator::trans('marketing.contact.attribute_email', locale: $locale),
            'phone' => PublicTranslator::trans('marketing.contact.attribute_phone', locale: $locale),
            'enquiry_type' => PublicTranslator::trans('marketing.contact.attribute_enquiry_type', locale: $locale),
            'subject' => PublicTranslator::trans('marketing.contact.attribute_subject', locale: $locale),
            'message' => PublicTranslator::trans('marketing.contact.attribute_message', locale: $locale),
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
