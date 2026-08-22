<?php

declare(strict_types=1);

namespace App\Http\Requests\PublicSite;

use App\Domains\Contact\Enums\ContactEnquiryType;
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
            'name.required' => PublicTranslator::trans('public/contact.validation_name_required'),
            'name.min' => PublicTranslator::trans('public/contact.validation_name_min', ['min' => 2]),
            'name.max' => PublicTranslator::trans('public/contact.validation_name_max', ['max' => 120]),
            'name.not_regex' => PublicTranslator::trans('public/contact.validation_name_not_regex'),
            'email.required' => PublicTranslator::trans('public/contact.validation_email_required'),
            'email.email' => PublicTranslator::trans('public/contact.validation_email_email'),
            'email.max' => PublicTranslator::trans('public/contact.validation_email_max', ['max' => 254]),
            'email.not_regex' => PublicTranslator::trans('public/contact.validation_email_not_regex'),
            'phone.max' => PublicTranslator::trans('public/contact.validation_phone_max', ['max' => 30]),
            'phone.regex' => PublicTranslator::trans('public/contact.validation_phone_regex'),
            'phone.not_regex' => PublicTranslator::trans('public/contact.validation_phone_not_regex'),
            'enquiry_type.required' => PublicTranslator::trans('public/contact.validation_enquiry_type_required'),
            'enquiry_type.enum' => PublicTranslator::trans('public/contact.validation_enquiry_type_enum'),
            'subject.required' => PublicTranslator::trans('public/contact.validation_subject_required'),
            'subject.min' => PublicTranslator::trans('public/contact.validation_subject_min', ['min' => 3]),
            'subject.max' => PublicTranslator::trans('public/contact.validation_subject_max', ['max' => 150]),
            'subject.not_regex' => PublicTranslator::trans('public/contact.validation_subject_not_regex'),
            'message.required' => PublicTranslator::trans('public/contact.validation_message_required'),
            'message.min' => PublicTranslator::trans('public/contact.validation_message_min', ['min' => 20]),
            'message.max' => PublicTranslator::trans('public/contact.validation_message_max', ['max' => 5000]),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => PublicTranslator::trans('public/contact.attribute_name'),
            'email' => PublicTranslator::trans('public/contact.attribute_email'),
            'phone' => PublicTranslator::trans('public/contact.attribute_phone'),
            'enquiry_type' => PublicTranslator::trans('public/contact.attribute_enquiry_type'),
            'subject' => PublicTranslator::trans('public/contact.attribute_subject'),
            'message' => PublicTranslator::trans('public/contact.attribute_message'),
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
