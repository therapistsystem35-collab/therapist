<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Domains\PublicIntake\Submissions\Services\ContactSubmissionAdminService;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/admin/contact-submissions/unviewed-count — the Contact Submissions sidebar badge
 * (today: App\Livewire\ContactSubmissionBadge, polled every 45 s).
 */
final class ContactSubmissionUnviewedCountController
{
    public function __invoke(ContactSubmissionAdminService $submissions): JsonResponse
    {
        return response()->json(['data' => ['unviewed_count' => $submissions->getUnviewedCount()]]);
    }
}
