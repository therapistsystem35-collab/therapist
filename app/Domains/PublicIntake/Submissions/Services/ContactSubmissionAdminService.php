<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\Submissions\Services;

use App\Domains\PublicIntake\Submissions\DTO\ContactSubmissionFilterData;
use App\Domains\PublicIntake\Submissions\Enums\ContactEnquiryType;
use App\Domains\PublicIntake\Submissions\Models\ContactSubmission;
use App\Domains\PublicIntake\Submissions\Repositories\ContactSubmissionReadStatusRepository;
use App\Domains\PublicIntake\Submissions\Repositories\ContactSubmissionRepository;
use App\Domains\PublicIntake\Submissions\Support\ContactSubmissionRowPresenter;
use App\Domains\PublicIntake\Submissions\Support\ContactUnviewedCountCache;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Throwable;

final class ContactSubmissionAdminService
{
    public function __construct(
        private readonly ContactSubmissionRepository $repository,
        private readonly ContactSubmissionReadStatusRepository $readStatusRepository,
    ) {}

    public function buildFilter(
        ?string $search = null,
        string $datePreset = 'all',
        string $dateFrom = '',
        string $dateTo = '',
        string $enquiryType = '',
    ): ContactSubmissionFilterData {
        [$from, $to] = $this->resolveDateRange($datePreset, $dateFrom, $dateTo);
        $normalizedSearch = trim((string) $search);

        return new ContactSubmissionFilterData(
            search: $normalizedSearch !== '' ? $normalizedSearch : null,
            dateFrom: $from,
            dateTo: $to,
            enquiryType: ContactEnquiryType::tryFrom($enquiryType),
        );
    }

    public function paginate(
        ContactSubmissionFilterData $filters,
        int $perPage,
        int $page = 1,
    ): LengthAwarePaginator {
        return $this->repository
            ->paginate($filters, $perPage, $page)
            ->through(static fn (ContactSubmission $submission): array => ContactSubmissionRowPresenter::present($submission));
    }

    /** @return Collection<int, array<string, mixed>> */
    public function listAll(ContactSubmissionFilterData $filters, int $limit): Collection
    {
        return $this->repository
            ->listAll($filters, $limit)
            ->map(static fn (ContactSubmission $submission): array => ContactSubmissionRowPresenter::present($submission));
    }

    /** @return array<string, mixed>|null */
    public function findPresented(int $id): ?array
    {
        $submission = $this->repository->find($id);

        return $submission !== null ? ContactSubmissionRowPresenter::present($submission) : null;
    }

    public function find(int $id): ?ContactSubmission
    {
        return $this->repository->find($id);
    }

    public function getUnviewedCount(): int
    {
        return ContactUnviewedCountCache::remember(
            fn (): int => $this->readStatusRepository->countUnviewed(),
        );
    }

    public function markAsViewed(ContactSubmission $submission): void
    {
        $this->readStatusRepository->markViewed($submission);
        ContactUnviewedCountCache::forget();
    }

    public function delete(int $submissionId): void
    {
        if (! $this->repository->delete($submissionId)) {
            throw new ModelNotFoundException('Contact submission not found.');
        }

        ContactUnviewedCountCache::forget();
    }

    /** @return array{0: ?CarbonImmutable, 1: ?CarbonImmutable} */
    private function resolveDateRange(string $preset, string $dateFrom, string $dateTo): array
    {
        if ($preset === 'custom') {
            if (blank($dateFrom) || blank($dateTo)) {
                return [null, null];
            }

            try {
                $from = CarbonImmutable::parse($dateFrom)->startOfDay();
                $to = CarbonImmutable::parse($dateTo)->endOfDay();
            } catch (Throwable) {
                return [null, null];
            }

            return $from->lte($to) ? [$from, $to] : [null, null];
        }

        $days = match ($preset) {
            'last_7' => 7,
            'last_30' => 30,
            'last_90' => 90,
            default => null,
        };

        if ($days === null) {
            return [null, null];
        }

        $today = CarbonImmutable::today();

        return [$today->subDays($days - 1)->startOfDay(), $today->endOfDay()];
    }
}
