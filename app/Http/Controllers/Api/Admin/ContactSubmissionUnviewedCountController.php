<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Domains\PublicIntake\Submissions\Services\ContactSubmissionAdminService;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * GET /api/admin/contact-submissions/unviewed-count — the Contact Submissions sidebar badge
 * (today: the SPA contact-submission badge poll, every 45 s).
 */
final class ContactSubmissionUnviewedCountController
{
    public function __invoke(ContactSubmissionAdminService $submissions): JsonResource
    {
        return new JsonResource(['unviewed_count' => $submissions->getUnviewedCount()]);
    }
}
