<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Support\EncryptedId;
use App\Domains\PublicIntake\Submissions\Enums\ContactEnquiryType;
use App\Domains\PublicIntake\Submissions\Models\ContactSubmission;
use App\Domains\PublicIntake\Submissions\Requests\ContactSubmissionAdminRules;
use App\Domains\PublicIntake\Submissions\Services\ContactSubmissionAdminService;
use App\Domains\Users\Models\User;
use App\Http\Controllers\Api\Admin\Support\AdminRecords;
use App\Http\Data\Admin\ContactSubmissions\ContactSubmissionDetailData;
use App\Http\Data\Admin\ContactSubmissions\ContactSubmissionRowData;
use App\Http\Data\Shared\OptionData;
use App\Http\Resources\MutationResultResource;
use App\Http\Resources\NumberedPageMeta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Admin contact submissions.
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
        AdminRecords::admin();

        $validated = $request->validate(ContactSubmissionAdminRules::list());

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
            $paginator = $submissions->paginate($filters, self::PER_PAGE, 1);
        }

        return new JsonResponse([
            'data' => array_map(ContactSubmissionRowData::forRow(...), array_values($paginator->items())),
            'meta' => NumberedPageMeta::withRange($paginator),
            'enquiry_types' => array_map(
                static fn (ContactEnquiryType $type): OptionData => new OptionData($type->value, $type->label()),
                ContactEnquiryType::cases(),
            ),
        ]);
    }

    public function show(Request $request, string $submission, ContactSubmissionAdminService $submissions): JsonResponse
    {
        AdminRecords::admin();

        $model = $submissions->find(EncryptedId::decode($submission));
        abort_if($model === null, 404);
        $this->authorizeView($request, $model);

        $submissions->markAsViewed($model);
        $presented = $submissions->findPresented((int) $model->getKey());
        abort_if($presented === null, 404);

        return new JsonResponse(['data' => ContactSubmissionDetailData::forRow($presented)]);
    }

    public function destroy(Request $request, string $submission, ContactSubmissionAdminService $submissions): JsonResponse
    {
        AdminRecords::admin();

        $id = EncryptedId::decode($submission);
        $model = $submissions->find($id);
        abort_if($model === null, 404);
        $this->authorizeDelete($request, $model);

        $submissions->delete($id);

        return MutationResultResource::deleted();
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
}
