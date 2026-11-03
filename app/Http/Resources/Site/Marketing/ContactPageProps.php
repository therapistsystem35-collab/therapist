<?php

declare(strict_types=1);

namespace App\Http\Resources\Site\Marketing;

use App\Domains\PublicIntake\Submissions\Support\ContactPageData;
use Illuminate\Http\Request;
use Illuminate\Support\ViewErrorBag;

/**
 * The `form` props of /{locale}/contact: the one-time form token, the enquiry types, the
 * flash and old input of a no-JS post, and the server's field errors. Labels are t() keys
 * (`marketing.contact.enquiry_type_{value}`), so only values travel.
 */
final class ContactPageProps
{
    /**
     * @param  array<string, mixed>  $formValues
     * @return array<string, mixed>
     */
    public static function make(Request $request, string $locale, array $formValues = [], ?string $contactError = null): array
    {
        $data = app(ContactPageData::class)->make($request, $formValues === [] ? $request->old() : $formValues, $contactError);
        $errors = $request->hasSession() ? $request->session()->get('errors') : null;
        $fieldErrors = [];

        if ($errors instanceof ViewErrorBag) {
            foreach ($errors->getBag('default')->messages() as $field => $messages) {
                $fieldErrors[$field] = (string) ($messages[0] ?? '');
            }
        }

        $success = $request->hasSession() ? $request->session()->get('contact_success') : null;
        $error = $data['contactError'] ?? ($request->hasSession() ? $request->session()->get('contact_error') : null);

        return [
            'action' => route('contact.store', ['locale' => $locale]),
            'token' => (string) $data['formToken'],
            'enquiryTypes' => array_values(array_map('strval', array_keys($data['enquiryTypes']))),
            'contactEmail' => (string) $data['contactEmail'],
            'privacyUrl' => route('policies', ['locale' => $locale]).'#privacy',
            'phoneCountriesUrl' => route('waiting-list.phone-countries'),
            'values' => (object) $data['formValues'],
            'errors' => (object) $fieldErrors,
            'success' => is_string($success) ? $success : null,
            'error' => is_string($error) ? $error : null,
        ];
    }
}
