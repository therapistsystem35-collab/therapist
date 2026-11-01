<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Support\EncryptedId;
use App\Domains\PublicIntake\Submissions\Enums\ContactEnquiryType;
use App\Domains\PublicIntake\Submissions\Models\ContactSubmission;
use App\Domains\PublicIntake\Submissions\Services\ContactSubmissionAdminService;
use App\Domains\Users\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Admin contact submissions (Filament ContactSubmissions).
 *
 * GET    /api/admin/contact-submissions
 * GET    /api/admin/contact-submissions/{submission}   EncryptedId, marks viewed
 * DELETE /api/admin/contact-submissions/{submission}
 *
 * CSV export stays POST /admin-dashboard/exports/contact-submissions.
 */
final class AdminContactSubmissionController
{
    private const int PER_PAGE = 10;

    public function index(Request $request, ContactSubmissionAdminService $submissions): JsonResponse
    {
        $this->ensureAdmin($request);

        $validated = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'search' => ['sometimes', 'nullable', 'string', 'max:254'],
            'date_preset' => ['sometimes', 'string', 'in:all,last_7,last_30,last_90,custom'],
            'date_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'date_to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'enquiry_type' => ['sometimes', 'nullable', 'string', 'max:64'],
        ]);

        $preset = (string) ($validated['date_preset'] ?? 'all');
        $enquiry = (string) ($validated['enquiry_type'] ?? 'all');
        if ($enquiry !== 'all' && ContactEnquiryType::tryFrom($enquiry) === null) {
            $enquiry = 'all';
        }

        $filters = $submissions->buildFilter(
            search: trim((string) ($validated['search'] ?? '')),
            datePreset: $preset,
            dateFrom: $preset === 'custom' ? (string) ($validated['date_from'] ?? '') : '',
            dateTo: $preset === 'custom' ? (string) ($validated['date_to'] ?? '') : '',
            enquiryType: $enquiry,
        );

        $page = (int) ($validated['page'] ?? 1);
        $paginator = $submissions->paginate($filters, self::PER_PAGE, $page);

        if ($paginator->isEmpty() && $paginator->total() > 0 && $page > 1) {
            $page = 1;
            $paginator = $submissions->paginate($filters, self::PER_PAGE, $page);
        }

        return response()->json([
            'data' => array_map($this->listRow(...), $paginator->items()),
            'meta' => [
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
            'enquiry_types' => array_map(
                static fn (ContactEnquiryType $type): array => [
                    'value' => $type->value,
                    'label' => $type->label(),
                ],
                ContactEnquiryType::cases(),
            ),
        ]);
    }

    public function show(Request $request, string $submission, ContactSubmissionAdminService $submissions): JsonResponse
    {
        $this->ensureAdmin($request);

        $model = $submissions->find(EncryptedId::decode($submission));
        abort_if($model === null, 404);
        $this->authorizeView($request, $model);

        $submissions->markAsViewed($model);
        $presented = $submissions->findPresented((int) $model->getKey());
        abort_if($presented === null, 404);

        return response()->json(['data' => $this->detailRow($presented)]);
    }

    public function destroy(Request $request, string $submission, ContactSubmissionAdminService $submissions): JsonResponse
    {
        $this->ensureAdmin($request);

        $id = EncryptedId::decode($submission);
        $model = $submissions->find($id);
        abort_if($model === null, 404);
        $this->authorizeDelete($request, $model);

        $submissions->delete($id);

        return response()->json(['data' => ['deleted' => true]]);
    }

    private function ensureAdmin(Request $request): void
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isAdmin(), 403);
    }

    private function authorizeView(Request $request, ContactSubmission $model): void
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->can('view', $model), 403);
    }

    private function authorizeDelete(Request $request, ContactSubmission $model): void
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->can('delete', $model), 403);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function listRow(array $row): array
    {
        return [
            'id' => EncryptedId::encode((int) $row['id']),
            'name' => (string) $row['name'],
            'enquiry_type' => (string) $row['enquiry_type'],
            'enquiry_type_badge_variant' => (string) $row['enquiry_type_badge_variant'],
            'subject' => (string) $row['subject'],
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function detailRow(array $row): array
    {
        return [
            'id' => EncryptedId::encode((int) $row['id']),
            'name' => (string) $row['name'],
            'email' => (string) $row['email'],
            'phone' => (string) $row['phone'],
            'enquiry_type' => (string) $row['enquiry_type'],
            'enquiry_type_badge_variant' => (string) $row['enquiry_type_badge_variant'],
            'subject' => (string) $row['subject'],
            'message' => (string) $row['message'],
            'ip_address' => (string) $row['ip_address'],
            'user_agent' => (string) $row['user_agent'],
            'submitted_at' => (string) $row['submitted_at'],
        ];
    }
}
