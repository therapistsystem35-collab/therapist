<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\Submissions\Repositories;

use App\Core\Support\Like;
use App\Domains\PublicIntake\Submissions\DTO\ContactSubmissionData;
use App\Domains\PublicIntake\Submissions\DTO\ContactSubmissionFilterData;
use App\Domains\PublicIntake\Submissions\Enums\ContactEnquiryType;
use App\Domains\PublicIntake\Submissions\Models\ContactSubmission;
use App\Domains\PublicIntake\Submissions\Support\WaitingListPhoneNormalizer;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ContactSubmissionRepository
{
    public function __construct(
        private readonly WaitingListPhoneNormalizer $phoneNormalizer,
    ) {}

    public function create(ContactSubmissionData $data): ContactSubmission
    {
        return ContactSubmission::create([
            'name' => $data->name,
            'email' => $data->email,
            'phone' => $data->phone,
            'phone_digits' => $data->enquiryType === ContactEnquiryType::WaitingList && $data->phone !== null
                ? $this->phoneNormalizer->digits($data->phone)
                : null,
            'enquiry_type' => $data->enquiryType->value,
            'subject' => $data->subject,
            'message' => $data->message,
            'ip_address' => $data->ipAddress,
            'user_agent' => $data->userAgent,
            'submitted_at' => $data->submittedAt,
        ]);
    }

    public function paginate(
        ContactSubmissionFilterData $filters,
        int $perPage,
        int $page = 1,
    ): LengthAwarePaginator {
        return $this->filteredQuery($filters)->paginate(
            perPage: $perPage,
            pageName: 'contactSubmissionsPage',
            page: $page,
        );
    }

    /** @return Collection<int, ContactSubmission> */
    public function listAll(ContactSubmissionFilterData $filters, int $limit): Collection
    {
        return $this->filteredQuery($filters)
            ->limit(max(1, $limit))
            ->get();
    }

    public function find(int $id): ?ContactSubmission
    {
        return ContactSubmission::query()->find($id);
    }

    public function delete(int $id): bool
    {
        $submission = $this->find($id);

        if ($submission === null) {
            return false;
        }

        return (bool) $submission->delete();
    }

    private function filteredQuery(ContactSubmissionFilterData $filters): Builder
    {
        $query = ContactSubmission::query()
            ->orderByRaw('COALESCE(submitted_at, created_at) DESC')
            ->orderByDesc('id');

        if ($filters->search !== null && $filters->search !== '') {
            $like = Like::contains($filters->search);

            $query->where(function (Builder $builder) use ($like): void {
                $builder->whereRaw('LOWER(name) LIKE LOWER(?)', [$like])
                    ->orWhereRaw('LOWER(email) LIKE LOWER(?)', [$like]);
            });
        }

        if ($filters->dateFrom !== null && $filters->dateTo !== null) {
            $query->whereBetween(
                DB::raw('COALESCE(submitted_at, created_at)'),
                [$filters->dateFrom, $filters->dateTo],
            );
        }

        if ($filters->enquiryType !== null) {
            $query->where('enquiry_type', $filters->enquiryType->value);
        }

        return $query;
    }
}
