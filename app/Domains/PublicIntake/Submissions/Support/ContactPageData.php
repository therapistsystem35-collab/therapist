<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\Submissions\Support;

use App\Domains\PublicIntake\Submissions\Enums\ContactEnquiryType;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

final class ContactPageData
{
    public function __construct(
        private readonly ContactFormProtection $protection,
    ) {}

    /**
     * @param  array<string, mixed>  $formValues
     * @return array<string, mixed>
     */
    public function make(Request $request, array $formValues = [], ?string $contactError = null): array
    {
        $safeFormValues = array_filter(
            Arr::only($formValues, [
                'name',
                'email',
                'phone',
                'enquiry_type',
                'subject',
                'message',
            ]),
            static fn (mixed $value): bool => is_string($value),
        );

        return [
            'contactEmail' => (string) config('contact.to_email'),
            'contactError' => $contactError,
            'enquiryTypes' => ContactEnquiryType::publicOptions(),
            'formToken' => $this->protection->issue($request),
            'formValues' => $safeFormValues,
        ];
    }
}
