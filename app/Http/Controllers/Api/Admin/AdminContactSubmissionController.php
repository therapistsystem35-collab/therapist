<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Support\EncryptedId;
use App\Domains\PublicIntake\Submissions\Enums\ContactEnquiryType;
use App\Domains\PublicIntake\Submissions\Models\ContactSubmission;
use App\Domains\PublicIntake\Submissions\Requests\ContactSubmissionAdminRules;
use App\Domains\PublicIntake\Submissions\Services\ContactSubmissionAdminService;
use App\Domains\Users\Models\User;
use App\Http\Resources\Admin\ContactSubmissions\ContactSubmissionDetailResource;
use App\Http\Resources\Admin\ContactSubmissions\ContactSubmissionRowResource;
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
        $this->ensureAdmin($request);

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

        return ContactSubmissionRowResource::collection(collect($paginator->items()))
            ->additional([
                'meta' => [
                    ...NumberedPageMeta::of($paginator),
                    'from' => $paginator->firstItem(),
                    'to' => $paginator->lastItem(),
                ],
                'enquiry_types' => ContactSubmissionRowResource::enquiryTypes(),
            ])
            ->response();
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

        return (new ContactSubmissionDetailResource($presented))->response();
    }

    public function destroy(Request $request, string $submission, ContactSubmissionAdminService $submissions): JsonResponse
    {
        $this->ensureAdmin($request);

        $id = EncryptedId::decode($submission);
        $model = $submissions->find($id);
        abort_if($model === null, 404);
        $this->authorizeDelete($request, $model);

        $submissions->delete($id);

        return MutationResultResource::deleted();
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
}
