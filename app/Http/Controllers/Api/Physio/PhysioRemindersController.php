<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Appointments\Models\AppointmentReminderMessage;
use App\Domains\Appointments\Presenters\TherapistReminderPagePresenter;
use App\Domains\Appointments\Requests\TherapistReminderListRules;
use App\Http\Data\Physio\Reminders\RemindersLockedData;
use App\Http\Data\Physio\Reminders\RemindersPageData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * The therapist's WhatsApp reminders log (/physio-dashboard/reminders).
 *
 * GET /api/physio/reminders?tab=upcoming|past&q=&status=&range=&page=
 *
 * Only the signed-in therapist's own reminders. A plan without reminders gets the lock props
 * (200, `locked: true`), never data: viewOwnLog is the gate.
 */
final class PhysioRemindersController
{
    public function index(Request $request, TherapistReminderPagePresenter $presenter): JsonResponse
    {
        if (Gate::denies('viewOwnLog', AppointmentReminderMessage::class)) {
            return new JsonResponse(['data' => RemindersLockedData::from($presenter->locked())]);
        }

        $validated = $request->validate(TherapistReminderListRules::rules());

        return new JsonResponse(['data' => RemindersPageData::from($presenter->page(
            therapistId: (int) $request->user()?->id,
            tab: (string) ($validated['tab'] ?? TherapistReminderListRules::TAB_PAST),
            search: (string) ($validated['q'] ?? ''),
            status: (string) ($validated['status'] ?? ''),
            range: (string) ($validated['range'] ?? ''),
            page: (int) ($validated['page'] ?? 1),
        ))]);
    }
}
