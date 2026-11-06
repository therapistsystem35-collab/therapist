<?php

declare(strict_types=1);

use App\Domains\Injuries\Exceptions\InvalidCaseStateException;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Repositories\InjuryRepository;
use App\Domains\Injuries\Services\PhysioCaseSessionGuard;
use App\Domains\Patients\Repositories\PatientRepository;
use App\Domains\Sessions\Repositories\SessionRepository;
use Symfony\Component\HttpKernel\Exception\HttpException;

it('authorizes patient ownership when link exists and blocks when missing or therapist is 0', function (): void {
    $patients = Mockery::mock(PatientRepository::class);
    $injuries = Mockery::mock(InjuryRepository::class);
    $sessions = Mockery::mock(SessionRepository::class);

    $patients->shouldReceive('therapistOwnsPatient')->with(10, 5)->andReturn(true);
    $patients->shouldReceive('therapistOwnsPatient')->with(11, 5)->andReturn(false);

    $guard = new PhysioCaseSessionGuard($patients, $injuries, $sessions);

    // Valid: should not throw
    $guard->authorizePatientOwnership(10, 5);

    // Invalid therapist 0: throws 403
    expect(fn () => $guard->authorizePatientOwnership(10, 0))
        ->toThrow(function (HttpException $e) {
            expect($e->getStatusCode())->toBe(403);
        });

    // Invalid ownership: throws 403
    expect(fn () => $guard->authorizePatientOwnership(11, 5))
        ->toThrow(function (HttpException $e) {
            expect($e->getStatusCode())->toBe(403);
        });
});

it('authorizes a case only when it is the patient\'s and the acting therapist\'s', function (): void {
    $patients = Mockery::mock(PatientRepository::class);
    $injuries = Mockery::mock(InjuryRepository::class);
    $sessions = Mockery::mock(SessionRepository::class);

    $injuries->shouldReceive('caseBelongsToPatientAndTherapist')->with(1, 20, 5)->andReturn(true);
    $injuries->shouldReceive('caseBelongsToPatientAndTherapist')->with(1, 20, 6)->andReturn(false);

    $guard = new PhysioCaseSessionGuard($patients, $injuries, $sessions);

    $guard->authorizeCaseOwnership(1, 20, 5);

    expect(fn () => $guard->authorizeCaseOwnership(1, 20, 6))
        ->toThrow(function (HttpException $e) {
            expect($e->getStatusCode())->toBe(403);
        });
});

it('authorizes session belonging to case', function (): void {
    $patients = Mockery::mock(PatientRepository::class);
    $injuries = Mockery::mock(InjuryRepository::class);
    $sessions = Mockery::mock(SessionRepository::class);

    $sessions->shouldReceive('sessionBelongsToCase')->with(100, 1)->andReturn(true);
    $sessions->shouldReceive('sessionBelongsToCase')->with(101, 1)->andReturn(false);

    $guard = new PhysioCaseSessionGuard($patients, $injuries, $sessions);

    $guard->authorizeSessionBelongsToCase(100, 1);

    expect(fn () => $guard->authorizeSessionBelongsToCase(101, 1))
        ->toThrow(function (HttpException $e) {
            expect($e->getStatusCode())->toBe(403);
        });
});

it('checks if case is closed and asserts case is open', function (): void {
    $patients = Mockery::mock(PatientRepository::class);
    $injuries = Mockery::mock(InjuryRepository::class);
    $sessions = Mockery::mock(SessionRepository::class);

    $guard = new PhysioCaseSessionGuard($patients, $injuries, $sessions);

    $openCase = new Injury(['status' => 'active']);
    $closedCase = new Injury(['status' => 'closed']);

    expect($guard->isCaseClosed(null))->toBeFalse();
    expect($guard->isCaseClosed($openCase))->toBeFalse();
    expect($guard->isCaseClosed($closedCase))->toBeTrue();

    // assert open case does not throw
    $guard->assertCaseOpen($openCase);

    // assert closed case throws InvalidCaseStateException
    expect(fn () => $guard->assertCaseOpen($closedCase, 'Case is closed.'))
        ->toThrow(InvalidCaseStateException::class, 'Case is closed.');
});
