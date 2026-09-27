<?php

declare(strict_types=1);

namespace App\Http\Requests\PublicSite;

use App\Domains\Contact\DTO\ContactSubmissionData;
use Illuminate\Foundation\Http\FormRequest;

final class ContactSubmissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:254'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
        ];
    }

    public function toData(): ContactSubmissionData
    {
        $validated = $this->validated();

        return new ContactSubmissionData(
            name: (string) $validated['name'],
            email: (string) $validated['email'],
            message: (string) $validated['message'],
        );
    }
}
