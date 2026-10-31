<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use App\Domains\Appointments\Support\AppointmentFieldGuard;
use Illuminate\Foundation\Http\FormRequest;

final class UpdatePhysioAppointmentScheduleRequest extends FormRequest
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
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'duration' => [
                'sometimes',
                'integer',
                'min:'.AppointmentFieldGuard::DURATION_MIN,
                'max:'.AppointmentFieldGuard::DURATION_MAX,
            ],
        ];
    }
}
