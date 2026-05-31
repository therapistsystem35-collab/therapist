<?php

use App\Domains\Appointments\DTO\CreateAppointmentData;
use App\Domains\Appointments\DTO\UpdateAppointmentData;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Interface\Repositories\IAppointmentRepository;
use App\Domains\Appointments\Interface\Services\IAppointmentService;
use App\Domains\Appointments\Models\AppointmentSchedule;
use Illuminate\Database\Eloquent\Collection;

// ═════════════════════════════════════════════════════════════════════════════
// IAppointmentRepository
// ═════════════════════════════════════════════════════════════════════════════

describe('IAppointmentRepository', function () {

    // ── Identity ──────────────────────────────────────────────────────────────

    it('exists at the expected namespace', function () {
        expect(interface_exists(IAppointmentRepository::class))->toBeTrue();
    });

    it('is an interface — not a class', function () {
        $r = new ReflectionClass(IAppointmentRepository::class);
        expect($r->isInterface())->toBeTrue();
    });

    it('is not abstract class', function () {
        $r = new ReflectionClass(IAppointmentRepository::class);
        // Interfaces are technically abstract; verify it is NOT a regular class
        expect($r->isInterface())->toBeTrue();
        expect($r->isInstantiable())->toBeFalse();
    });

    // ── Method existence ──────────────────────────────────────────────────────

    it('declares every required method', function () {
        $expected = [
            'getForMonth',
            'getForRange',
            'getForDate',
            'findForTherapist',
            'create',
            'update',
            'updateStatus',
            'delete',
            'countForWeek',
            'countByStatusForWeek',
            'countUniquePatientsForWeek',
            'countForDate',
            'countForRange',
        ];

        $r = new ReflectionClass(IAppointmentRepository::class);
        $actual = array_map(
            fn (ReflectionMethod $m) => $m->getName(),
            $r->getMethods()
        );

        foreach ($expected as $method) {
            expect($actual)->toContain($method);
        }
    });

    // ── Return type contracts ─────────────────────────────────────────────────

    it('getForMonth returns Collection', function () {
        $m = new ReflectionMethod(IAppointmentRepository::class, 'getForMonth');
        expect((string) $m->getReturnType())->toBe(Collection::class);
    });

    it('getForRange returns Collection', function () {
        $m = new ReflectionMethod(IAppointmentRepository::class, 'getForRange');
        expect((string) $m->getReturnType())->toBe(Collection::class);
    });

    it('getForDate returns Collection', function () {
        $m = new ReflectionMethod(IAppointmentRepository::class, 'getForDate');
        expect((string) $m->getReturnType())->toBe(Collection::class);
    });

    it('findForTherapist returns nullable AppointmentSchedule', function () {
        $m = new ReflectionMethod(IAppointmentRepository::class, 'findForTherapist');
        $type = $m->getReturnType();

        expect($type)->not->toBeNull();
        expect($type->allowsNull())->toBeTrue();
        expect((string) $type)->toBe('?' . AppointmentSchedule::class);
    });

    it('create returns AppointmentSchedule', function () {
        $m = new ReflectionMethod(IAppointmentRepository::class, 'create');
        expect((string) $m->getReturnType())->toBe(AppointmentSchedule::class);
    });

    it('update returns AppointmentSchedule', function () {
        $m = new ReflectionMethod(IAppointmentRepository::class, 'update');
        expect((string) $m->getReturnType())->toBe(AppointmentSchedule::class);
    });

    it('updateStatus returns void', function () {
        $m = new ReflectionMethod(IAppointmentRepository::class, 'updateStatus');
        expect((string) $m->getReturnType())->toBe('void');
    });

    it('delete returns void', function () {
        $m = new ReflectionMethod(IAppointmentRepository::class, 'delete');
        expect((string) $m->getReturnType())->toBe('void');
    });

    it('countForWeek returns int', function () {
        $m = new ReflectionMethod(IAppointmentRepository::class, 'countForWeek');
        expect((string) $m->getReturnType())->toBe('int');
    });

    it('countByStatusForWeek returns int', function () {
        $m = new ReflectionMethod(IAppointmentRepository::class, 'countByStatusForWeek');
        expect((string) $m->getReturnType())->toBe('int');
    });

    it('countUniquePatientsForWeek returns int', function () {
        $m = new ReflectionMethod(IAppointmentRepository::class, 'countUniquePatientsForWeek');
        expect((string) $m->getReturnType())->toBe('int');
    });

    it('countForDate returns int', function () {
        $m = new ReflectionMethod(IAppointmentRepository::class, 'countForDate');
        expect((string) $m->getReturnType())->toBe('int');
    });

    it('countForRange returns int', function () {
        $m = new ReflectionMethod(IAppointmentRepository::class, 'countForRange');
        expect((string) $m->getReturnType())->toBe('int');
    });

    it('countForRange status param is nullable string', function () {
        $m = new ReflectionMethod(IAppointmentRepository::class, 'countForRange');
        $params = $m->getParameters();

        $statusParam = collect($params)->first(
            fn (ReflectionParameter $p) => $p->getName() === 'status'
        );

        expect($statusParam)->not->toBeNull();
        expect($statusParam->allowsNull())->toBeTrue();
        expect((string) $statusParam->getType())->toBe('?string');
    });

    // ── Parameter contracts ───────────────────────────────────────────────────

    it('updateStatus accepts AppointmentStatus enum', function () {
        $m = new ReflectionMethod(IAppointmentRepository::class, 'updateStatus');
        $params = $m->getParameters();

        expect($params)->toHaveCount(2);
        expect((string) $params[1]->getType())->toBe(AppointmentStatus::class);
    });

    it('countByStatusForWeek accepts AppointmentStatus enum', function () {
        $m = new ReflectionMethod(IAppointmentRepository::class, 'countByStatusForWeek');
        $params = $m->getParameters();

        $statusParam = collect($params)->first(
            fn (ReflectionParameter $p) => $p->getName() === 'status'
        );

        expect($statusParam)->not->toBeNull();
        expect((string) $statusParam->getType())->toBe(AppointmentStatus::class);
    });

    // ── Concrete implementation check (skips when class not yet authored) ────

    it('AppointmentRepository implements IAppointmentRepository', function () {
        $class = 'App\\Domains\\Appointments\\Repositories\\AppointmentRepository';

        if (! class_exists($class)) {
            test()->markTestSkipped('AppointmentRepository concrete class not authored yet (later task).');
        }

        expect(in_array(IAppointmentRepository::class, class_implements($class), true))
            ->toBeTrue();
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// IAppointmentService
// ═════════════════════════════════════════════════════════════════════════════

describe('IAppointmentService', function () {

    // ── Identity ──────────────────────────────────────────────────────────────

    it('exists at the expected namespace', function () {
        expect(interface_exists(IAppointmentService::class))->toBeTrue();
    });

    it('is an interface — not a class', function () {
        $r = new ReflectionClass(IAppointmentService::class);
        expect($r->isInterface())->toBeTrue();
    });

    it('is not instantiable', function () {
        $r = new ReflectionClass(IAppointmentService::class);
        expect($r->isInterface())->toBeTrue();
        expect($r->isInstantiable())->toBeFalse();
    });

    // ── Method existence ──────────────────────────────────────────────────────

    it('declares every required method', function () {
        $expected = [
            'create',
            'update',
            'confirm',
            'complete',
            'cancel',
            'markNoShow',
            'delete',
            'linkSession',
        ];

        $r = new ReflectionClass(IAppointmentService::class);
        $actual = array_map(
            fn (ReflectionMethod $m) => $m->getName(),
            $r->getMethods()
        );

        foreach ($expected as $method) {
            expect($actual)->toContain($method);
        }
    });

    // ── Return type contracts ─────────────────────────────────────────────────

    it('create returns AppointmentSchedule', function () {
        $m = new ReflectionMethod(IAppointmentService::class, 'create');
        expect((string) $m->getReturnType())->toBe(AppointmentSchedule::class);
    });

    it('update returns AppointmentSchedule', function () {
        $m = new ReflectionMethod(IAppointmentService::class, 'update');
        expect((string) $m->getReturnType())->toBe(AppointmentSchedule::class);
    });

    it('confirm returns void', function () {
        $m = new ReflectionMethod(IAppointmentService::class, 'confirm');
        expect((string) $m->getReturnType())->toBe('void');
    });

    it('complete returns void', function () {
        $m = new ReflectionMethod(IAppointmentService::class, 'complete');
        expect((string) $m->getReturnType())->toBe('void');
    });

    it('cancel returns void', function () {
        $m = new ReflectionMethod(IAppointmentService::class, 'cancel');
        expect((string) $m->getReturnType())->toBe('void');
    });

    it('markNoShow returns void', function () {
        $m = new ReflectionMethod(IAppointmentService::class, 'markNoShow');
        expect((string) $m->getReturnType())->toBe('void');
    });

    it('delete returns void', function () {
        $m = new ReflectionMethod(IAppointmentService::class, 'delete');
        expect((string) $m->getReturnType())->toBe('void');
    });

    it('linkSession returns void', function () {
        $m = new ReflectionMethod(IAppointmentService::class, 'linkSession');
        expect((string) $m->getReturnType())->toBe('void');
    });

    // ── Parameter contracts ───────────────────────────────────────────────────

    it('create accepts CreateAppointmentData DTO', function () {
        $m = new ReflectionMethod(IAppointmentService::class, 'create');
        $params = $m->getParameters();

        expect($params)->toHaveCount(1);
        expect((string) $params[0]->getType())->toBe(CreateAppointmentData::class);
    });

    it('update accepts UpdateAppointmentData DTO and therapistId separately', function () {
        $m = new ReflectionMethod(IAppointmentService::class, 'update');
        $params = $m->getParameters();

        expect($params)->toHaveCount(2);
        expect((string) $params[0]->getType())->toBe(UpdateAppointmentData::class);
        expect($params[1]->getName())->toBe('therapistId');
        expect((string) $params[1]->getType())->toBe('int');
    });

    it('every status-transition method takes (int $id, int $therapistId)', function () {
        foreach (['confirm', 'complete', 'cancel', 'markNoShow', 'delete'] as $method) {
            $m = new ReflectionMethod(IAppointmentService::class, $method);
            $params = $m->getParameters();

            expect($params)->toHaveCount(2);
            expect((string) $params[0]->getType())->toBe('int');
            expect((string) $params[1]->getType())->toBe('int');
            expect($params[1]->getName())->toBe('therapistId');
        }
    });

    it('linkSession takes (appointmentId, sessionId, therapistId)', function () {
        $m = new ReflectionMethod(IAppointmentService::class, 'linkSession');
        $params = $m->getParameters();

        expect($params)->toHaveCount(3);
        expect($params[0]->getName())->toBe('appointmentId');
        expect($params[1]->getName())->toBe('sessionId');
        expect($params[2]->getName())->toBe('therapistId');

        foreach ($params as $p) {
            expect((string) $p->getType())->toBe('int');
        }
    });

    // ── Concrete implementation check (skips when class not yet authored) ────

    it('AppointmentService implements IAppointmentService', function () {
        $class = 'App\\Domains\\Appointments\\Services\\AppointmentService';

        if (! class_exists($class)) {
            test()->markTestSkipped('AppointmentService concrete class not authored yet (later task).');
        }

        expect(in_array(IAppointmentService::class, class_implements($class), true))
            ->toBeTrue();
    });
});
