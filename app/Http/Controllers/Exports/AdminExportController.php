<?php

declare(strict_types=1);

namespace App\Http\Controllers\Exports;

use App\Domains\Exports\Actions\RequestAdminExportAction;
use App\Domains\Exports\DTO\RequestAdminExportData;
use App\Domains\Exports\Enums\AdminExportType;
use App\Domains\Exports\Exceptions\AdminExportAlreadyInProgressException;
use App\Domains\Exports\Models\AdminExportRequest;
use App\Domains\PublicIntake\Submissions\Enums\ContactEnquiryType;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;

final class AdminExportController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly RequestAdminExportAction $requestExportAction,
    ) {}

    public function analytics(Request $request): RedirectResponse|JsonResponse
    {
        $this->decryptFilterIds($request);

        $validated = $request->validate([
            'period' => ['nullable', Rule::in(['7_days', '30_days', '90_days', '12_months', 'custom'])],
            'date_from' => ['nullable', 'required_if:period,custom', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'required_if:period,custom', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'compare' => ['nullable', 'boolean'],
            'plan_id' => ['nullable', 'integer', Rule::exists('subscription_plans', 'id')],
            'therapist_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('role', 'therapist')->whereNull('deleted_at')],
        ]);

        return $this->queueExport(AdminExportType::AnalyticsCsv, [
            'period' => (string) ($validated['period'] ?? '30_days'),
            'date_from' => (string) ($validated['date_from'] ?? ''),
            'date_to' => (string) ($validated['date_to'] ?? ''),
            'compare' => (bool) ($validated['compare'] ?? true),
            'plan_id' => isset($validated['plan_id']) ? (int) $validated['plan_id'] : null,
            'therapist_id' => isset($validated['therapist_id']) ? (int) $validated['therapist_id'] : null,
        ]);
    }

    public function patients(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:254'],
            'therapist_search' => ['nullable', 'string', 'max:254'],
            'case_status' => ['nullable', Rule::in(['open', 'closed'])],
            'account_status' => ['nullable', Rule::in(['active', 'disabled'])],
        ]);

        return $this->queueExport(AdminExportType::PatientsXlsx, [
            'search' => (string) ($validated['search'] ?? ''),
            'therapist_search' => (string) ($validated['therapist_search'] ?? ''),
            'case_status' => (string) ($validated['case_status'] ?? ''),
            'account_status' => (string) ($validated['account_status'] ?? ''),
        ]);
    }

    public function contactSubmissions(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:254'],
            'date_preset' => ['nullable', Rule::in(['all', 'last_7', 'last_30', 'last_90', 'custom'])],
            'date_from' => ['nullable', 'required_if:date_preset,custom', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'required_if:date_preset,custom', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'enquiry_type' => ['nullable', Rule::enum(ContactEnquiryType::class)],
        ]);

        return $this->queueExport(AdminExportType::ContactSubmissionsCsv, [
            'search' => (string) ($validated['search'] ?? ''),
            'date_preset' => (string) ($validated['date_preset'] ?? 'all'),
            'date_from' => (string) ($validated['date_from'] ?? ''),
            'date_to' => (string) ($validated['date_to'] ?? ''),
            'enquiry_type' => isset($validated['enquiry_type'])
                ? (string) (is_string($validated['enquiry_type'])
                    ? $validated['enquiry_type']
                    : $validated['enquiry_type']->value)
                : '',
        ]);
    }

    /**
     * The Filament form posts integer ids. The React page posts EncryptedId.
     * Both become the integer the export payload already stores.
     */
    private function decryptFilterIds(Request $request): void
    {
        $merged = [];

        foreach (['plan_id', 'therapist_id'] as $field) {
            $value = $request->input($field);

            if (! is_string($value) || $value === '' || ctype_digit($value)) {
                continue;
            }

            try {
                $id = Crypt::decryptString($value);
            } catch (DecryptException) {
                continue;
            }

            if (ctype_digit($id) && (int) $id > 0) {
                $merged[$field] = (int) $id;
            }
        }

        if ($merged !== []) {
            $request->merge($merged);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function queueExport(AdminExportType $type, array $payload): RedirectResponse|JsonResponse
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $this->authorize('create', AdminExportRequest::class);

        $adminId = (int) auth()->id();
        $wantsJson = request()->expectsJson() || request()->wantsJson();

        try {
            $this->requestExportAction->execute(new RequestAdminExportData(
                exportType: $type,
                adminId: $adminId,
                requestedBy: $adminId,
                payload: $payload,
            ));

            $title = 'Export queued';
            $body = 'We will notify you when your file is ready.';

            if ($wantsJson) {
                return response()->json([
                    'status' => 'queued',
                    'title' => $title,
                    'body' => $body,
                ]);
            }

            Notification::make()
                ->title($title)
                ->body($body)
                ->info()
                ->send();
        } catch (AdminExportAlreadyInProgressException $exception) {
            $title = 'Export already in progress';
            $body = $exception->getMessage();

            if ($wantsJson) {
                return response()->json([
                    'status' => 'already_in_progress',
                    'title' => $title,
                    'body' => $body,
                ]);
            }

            Notification::make()
                ->title($title)
                ->body($body)
                ->warning()
                ->send();
        }

        return redirect()->back();
    }
}
