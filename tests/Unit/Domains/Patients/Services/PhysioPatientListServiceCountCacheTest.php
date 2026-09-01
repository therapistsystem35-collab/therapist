<?php

declare(strict_types=1);

use App\Domains\Patients\DTO\Patient\PhysioPatientListFilterData;
use App\Domains\Patients\Interface\Services\IPhysioPatientListService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Support\PhysioPatientListCacheInvalidator;
use Illuminate\Support\Facades\DB;

it('caches countForTherapist results for the same therapist and filters', function (): void {
    $therapist = makeTherapistProfile();
    Patient::factory()->count(5)->create(['therapist_id' => $therapist->user_id]);

    $service = app(IPhysioPatientListService::class);
    $filters = new PhysioPatientListFilterData();
    $therapistUserId = (int) $therapist->user_id;

    $service->countForTherapist($therapistUserId, $filters);

    DB::flushQueryLog();
    DB::enableQueryLog();

    $service->countForTherapist($therapistUserId, $filters);

    expect(count(DB::getQueryLog()))->toBe(0);
});

it('re-queries after physio patient list cache invalidation', function (): void {
    $therapist = makeTherapistProfile();
    Patient::factory()->count(3)->create(['therapist_id' => $therapist->user_id]);

    $service = app(IPhysioPatientListService::class);
    $filters = new PhysioPatientListFilterData();
    $therapistUserId = (int) $therapist->user_id;

    $service->countForTherapist($therapistUserId, $filters);
    PhysioPatientListCacheInvalidator::forgetForTherapist($therapistUserId);

    DB::flushQueryLog();
    DB::enableQueryLog();

    $service->countForTherapist($therapistUserId, $filters);

    expect(count(DB::getQueryLog()))->toBeGreaterThan(0);
});

it('shares cache between countCaseloadForTherapist and empty-filter countForTherapist', function (): void {
    $therapist = makeTherapistProfile();
    Patient::factory()->count(4)->create(['therapist_id' => $therapist->user_id]);

    $service = app(IPhysioPatientListService::class);
    $therapistUserId = (int) $therapist->user_id;

    $service->countForTherapist($therapistUserId, new PhysioPatientListFilterData());

    DB::flushQueryLog();
    DB::enableQueryLog();

    $service->countCaseloadForTherapist($therapistUserId);

    expect(count(DB::getQueryLog()))->toBe(0);
});

it('produces stable fingerprints for equivalent filters', function (): void {
    $empty = new PhysioPatientListFilterData();
    $normalized = new PhysioPatientListFilterData(
        search: '',
        caseStatusFilter: '',
        accountStatusFilter: '',
        practiceTypeFilter: '',
    );

    expect($empty->cacheFingerprint())->toBe($normalized->cacheFingerprint());
});

it('produces different fingerprints when search or case status changes', function (): void {
    $base = new PhysioPatientListFilterData();
    $withSearch = new PhysioPatientListFilterData(search: 'ana');
    $withCase = new PhysioPatientListFilterData(caseStatusFilter: 'open');

    expect($base->cacheFingerprint())->not->toBe($withSearch->cacheFingerprint())
        ->and($base->cacheFingerprint())->not->toBe($withCase->cacheFingerprint());
});
