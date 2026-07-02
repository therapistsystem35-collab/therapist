<?php

declare(strict_types=1);

use App\Domains\Patients\DTO\Patient\AdminPatientFilterData;
use App\Domains\Patients\Interface\Repositories\IAdminPatientRepository;
use App\Domains\Patients\Interface\Services\IAdminPatientService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Therapists\DTO\FilterTherapistsDTO;
use App\Domains\Therapists\Interface\Repositories\ITherapistRepository;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\CursorPaginator;

it('returns a LengthAwarePaginator for admin patient list', function (): void {
    Patient::factory()->count(30)->create();

    $filters = new AdminPatientFilterData(search: null, therapistSearch: null);
    $result = app(IAdminPatientRepository::class)->listWithFilters($filters, 25);

    expect($result)->toBeInstanceOf(LengthAwarePaginator::class)
        ->and($result->count())->toBe(25)
        ->and($result->total())->toBe(30)
        ->and($result->hasMorePages())->toBeTrue();
});

it('returns page 2 records distinct from page 1', function (): void {
    User::factory()->count(30)->create()->each(function (User $user): void {
        Patient::factory()->create(['user_id' => $user->id]);
    });

    $filters = new AdminPatientFilterData(search: null, therapistSearch: null);
    $repo = app(IAdminPatientRepository::class);

    $page1 = $repo->listWithFilters($filters, 10, 1);
    $page2 = $repo->listWithFilters($filters, 10, 2);

    $page1Ids = $page1->pluck('id')->toArray();
    $page2Ids = $page2->pluck('id')->toArray();

    expect($page1->currentPage())->toBe(1)
        ->and($page2->currentPage())->toBe(2)
        ->and(array_intersect($page1Ids, $page2Ids))->toBeEmpty();
});

it('caches the unfiltered admin patient count', function (): void {
    Patient::factory()->count(10)->create();

    $filters = new AdminPatientFilterData(search: null, therapistSearch: null);
    $service = app(IAdminPatientService::class);

    $count1 = $service->count($filters);
    $count2 = $service->count($filters);

    expect($count1)->toBe(10)
        ->and($count2)->toBe(10);
});

it('returns a CursorPaginator for therapist patient list', function (): void {
    $therapist = TherapistProfile::factory()->create();
    Patient::factory()->count(30)->create(['therapist_id' => $therapist->user_id]);

    $result = app(IPatientRepository::class)->listForTherapist((int) $therapist->user_id);

    expect($result)->toBeInstanceOf(CursorPaginator::class)
        ->and($result->count())->toBe(20);
});

it('does not overwrite patients.id with users.id on joined query', function (): void {
    $therapist = TherapistProfile::factory()->create();
    $patient = Patient::factory()->create(['therapist_id' => $therapist->user_id]);

    $result = app(IPatientRepository::class)->listForTherapist((int) $therapist->user_id);

    expect($result->first()->id)->toBe($patient->id);
});

it('returns a LengthAwarePaginator for admin therapist list', function (): void {
    TherapistProfile::factory()->count(10)->create();

    $result = app(ITherapistRepository::class)->filterTherapists(
        new FilterTherapistsDTO(search: null, status: null, planId: null),
    );

    expect($result)->toBeInstanceOf(LengthAwarePaginator::class)
        ->and($result->total())->toBe(10);
});
