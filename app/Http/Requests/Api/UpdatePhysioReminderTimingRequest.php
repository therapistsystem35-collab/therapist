<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use App\Domains\Therapists\Enums\ReminderMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdatePhysioReminderTimingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reminder_mode' => ['required', 'string', Rule::enum(ReminderMode::class)],
            'reminder_time' => ['nullable', 'string', 'regex:/^\d{1,2}:\d{2}(:\d{2})?$/'],
        ];
    }
}
