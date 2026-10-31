<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use App\Domains\Appointments\Support\TherapistTimezone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdatePhysioTimezoneRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isPhysioTherapist() === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'timezone' => ['required', 'string', Rule::in(TherapistTimezone::identifiers())],
        ];
    }
}
