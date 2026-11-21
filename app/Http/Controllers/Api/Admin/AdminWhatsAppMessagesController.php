<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Support\EncryptedId;
use App\Core\Support\PeriodPresetRange;
use App\Domains\Appointments\Services\WhatsAppReminderAdminService;
use App\Domains\Automation\DTO\WhatsAppMessageFilterData;
use App\Domains\Automation\Models\OutboundMessage;
use App\Domains\Automation\Repositories\OutboundMessageReadRepository;
use App\Domains\Automation\Requests\WhatsAppMessageListRules;
use App\Domains\Automation\Services\WhatsAppMessageAdminService;
use App\Http\Resources\Admin\WhatsAppMessages\WhatsAppMessageDetailResource;
use App\Http\Resources\Admin\WhatsAppMessages\WhatsAppMessageOptionsResource;
use App\Http\Resources\Admin\WhatsAppMessages\WhatsAppMessageRowResource;
use App\Http\Resources\Admin\WhatsAppMessages\WhatsAppMessageSummaryResource;
use App\Http\Resources\NumberedPageMeta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Admin WhatsApp Messages: every message in `outbound_messages`, of every type, read only.
 *
 * GET /api/admin/whatsapp-messages?q=&status=&therapist=&type=&reason=&source=&period=&from=&to=&per_page=&page=
 * GET /api/admin/whatsapp-messages/{message}
 *
 * Both are gated by OutboundMessagePolicy (admins only). Ids are EncryptedId strings. The list never carries a
 * phone number or message text; the detail decrypts them for the one message asked for. A page past the end
 * answers the first page (`meta.current_page` says which one came back).
 */
final class AdminWhatsAppMessagesController
{
    public function index(Request $request, WhatsAppMessageAdminService $messages): JsonResponse
    {
        Gate::authorize('viewAny', OutboundMessage::class);

        $validated = $request->validate(WhatsAppMessageListRules::rules());

        $preset = (string) ($validated['period'] ?? PeriodPresetRange::DEFAULT);
        [$from, $to] = $messages->periodRange($preset, (string) ($validated['from'] ?? ''), (string) ($validated['to'] ?? ''));

        $filters = new WhatsAppMessageFilterData(
            from: $from,
            to: $to,
            search: trim((string) ($validated['q'] ?? '')),
            status: (string) ($validated['status'] ?? 'all') ?: 'all',
            therapistId: ($validated['therapist'] ?? '') !== '' ? EncryptedId::tryDecode((string) $validated['therapist']) : null,
            type: (string) ($validated['type'] ?? 'all') ?: 'all',
            errorReason: (string) ($validated['reason'] ?? 'all') ?: 'all',
            source: (string) ($validated['source'] ?? 'all') ?: 'all',
        );

        $perPage = (int) ($validated['per_page'] ?? WhatsAppMessageListRules::defaultPerPage());
        $page = (int) ($validated['page'] ?? 1);
        $rows = $messages->paginate($filters, $page, $perPage);

        if ($rows->isEmpty() && $rows->total() > 0 && $page > 1) {
            $rows = $messages->paginate($filters, 1, $perPage);
        }

        return WhatsAppMessageRowResource::collection(collect($rows->items()))
            ->additional([
                'meta' => NumberedPageMeta::withRange($rows),
                'summary' => (new WhatsAppMessageSummaryResource($messages->summary($filters)))->resolve(),
                'options' => (new WhatsAppMessageOptionsResource([
                    'therapists' => $messages->therapistOptions(),
                    'reasons' => $messages->errorReasonOptions(),
                    'per_page' => WhatsAppMessageListRules::perPageOptions(),
                ]))->resolve(),
                'period' => [
                    'preset' => $preset,
                    'from' => $from?->toDateString(),
                    'to' => $to->toDateString(),
                    'first_message_at' => $preset === 'all' ? $messages->firstMessageAt()?->toDateString() : null,
                ],
            ])
            ->response();
    }

    public function show(
        string $message,
        OutboundMessageReadRepository $log,
        WhatsAppMessageAdminService $messages,
        WhatsAppReminderAdminService $reminders,
    ): JsonResponse {
        $record = $log->find(EncryptedId::decode($message));
        abort_if($record === null, 404);
        Gate::authorize('view', $record);

        $details = $messages->details((int) $record->id);
        abort_if($details === null, 404);

        $reminderId = $details['reminder_id'];
        unset($details['reminder_id']);
        $reminder = $reminderId !== null ? $reminders->details((int) $reminderId) : null;

        return (new WhatsAppMessageDetailResource(
            $reminder !== null ? WhatsAppMessageAdminService::withReminder($details, $reminder) : $details,
        ))->response();
    }
}
