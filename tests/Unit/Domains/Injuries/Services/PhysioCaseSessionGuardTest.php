<?php

declare(strict_types=1);

use App\Domains\Injuries\Exceptions\InvalidCaseStateException;
use App\Domains\Injuries\Interface\Repositories\IInjuryRepository;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Services\PhysioCaseSessionGuard;
use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Sessions\Interface\Repositories\ISessionRepository;
use Symfony\Component\HttpKernel\Exception\HttpException;

it('authorizes patient ownership when link exists and blocks when missing or therapist is 0', function (): void {
    $patients = Mockery::mock(IPatientRepository::class);
    $injuries = Mockery::mock(IInjuryRepository::class);
    $sessions = Mockery::mock(ISessionRepository::class);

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

it('authorizes case belonging to patient', function (): void {
    $patients = Mockery::mock(IPatientRepository::class);
    $injuries = Mockery::mock(IInjuryRepository::class);
    $sessions = Mockery::mock(ISessionRepository::class);

    $injuries->shouldReceive('caseBelongsToPatient')->with(1, 20)->andReturn(true);
    $injuries->shouldReceive('caseBelongsToPatient')->with(2, 20)->andReturn(false);

    $guard = new PhysioCaseSessionGuard($patients, $injuries, $sessions);

    $guard->authorizeCaseBelongsToPatient(1, 20);

    expect(fn () => $guard->authorizeCaseBelongsToPatient(2, 20))
        ->toThrow(function (HttpException $e) {
            expect($e->getStatusCode())->toBe(403);
        });
});

it('authorizes session belonging to case', function (): void {
    $patients = Mockery::mock(IPatientRepository::class);
    $injuries = Mockery::mock(IInjuryRepository::class);
    $sessions = Mockery::mock(ISessionRepository::class);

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
    $patients = Mockery::mock(IPatientRepository::class);
    $injuries = Mockery::mock(IInjuryRepository::class);
    $sessions = Mockery::mock(ISessionRepository::class);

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
