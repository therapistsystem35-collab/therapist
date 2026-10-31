<?php

use App\Domains\Appointments\DTO\CreateAppointmentData;
use App\Domains\Appointments\DTO\UpdateAppointmentData;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentStatusSource;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Appointments\Services\AppointmentService;
use Illuminate\Database\Eloquent\Collection;

// ═════════════════════════════════════════════════════════════════════════════
// AppointmentRepository
// ═════════════════════════════════════════════════════════════════════════════

describe('AppointmentRepository', function () {

    // ── Identity ──────────────────────────────────────────────────────────────

    it('exists at the expected namespace', function () {
        expect(class_exists(AppointmentRepository::class))->toBeTrue();
    });

    it('is a concrete class — not an interface', function () {
        $r = new ReflectionClass(AppointmentRepository::class);
        expect($r->isInterface())->toBeFalse();
        expect($r->isInstantiable())->toBeTrue();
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
            'countHeldInRange',
            'countByStatusForWeek',
            'countForDate',
            'countForRange',
        ];

        $r = new ReflectionClass(AppointmentRepository::class);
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
        $m = new ReflectionMethod(AppointmentRepository::class, 'getForMonth');
        expect((string) $m->getReturnType())->toBe(Collection::class);
    });

    it('getForRange returns Collection', function () {
        $m = new ReflectionMethod(AppointmentRepository::class, 'getForRange');
        expect((string) $m->getReturnType())->toBe(Collection::class);
    });

    it('getForDate returns Collection', function () {
        $m = new ReflectionMethod(AppointmentRepository::class, 'getForDate');
        expect((string) $m->getReturnType())->toBe(Collection::class);
    });

    it('findForTherapist returns nullable AppointmentSchedule', function () {
        $m = new ReflectionMethod(AppointmentRepository::class, 'findForTherapist');
        $type = $m->getReturnType();

        expect($type)->not->toBeNull();
        expect($type->allowsNull())->toBeTrue();
        expect((string) $type)->toBe('?'.AppointmentSchedule::class);
    });

    it('create returns AppointmentSchedule', function () {
        $m = new ReflectionMethod(AppointmentRepository::class, 'create');
        expect((string) $m->getReturnType())->toBe(AppointmentSchedule::class);
    });

    it('update returns AppointmentSchedule', function () {
        $m = new ReflectionMethod(AppointmentRepository::class, 'update');
        expect((string) $m->getReturnType())->toBe(AppointmentSchedule::class);
    });

    it('updateStatus returns void', function () {
        $m = new ReflectionMethod(AppointmentRepository::class, 'updateStatus');
        expect((string) $m->getReturnType())->toBe('void');
    });

    it('delete returns void', function () {
        $m = new ReflectionMethod(AppointmentRepository::class, 'delete');
        expect((string) $m->getReturnType())->toBe('void');
    });

    it('countHeldInRange returns int', function () {
        $m = new ReflectionMethod(AppointmentRepository::class, 'countHeldInRange');
        expect((string) $m->getReturnType())->toBe('int');
    });

    it('countByStatusForWeek returns int', function () {
        $m = new ReflectionMethod(AppointmentRepository::class, 'countByStatusForWeek');
        expect((string) $m->getReturnType())->toBe('int');
    });

    it('countForDate returns int', function () {
        $m = new ReflectionMethod(AppointmentRepository::class, 'countForDate');
        expect((string) $m->getReturnType())->toBe('int');
    });

    it('countForRange returns int', function () {
        $m = new ReflectionMethod(AppointmentRepository::class, 'countForRange');
        expect((string) $m->getReturnType())->toBe('int');
    });

    it('countForRange status param is nullable string', function () {
        $m = new ReflectionMethod(AppointmentRepository::class, 'countForRange');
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
        $m = new ReflectionMethod(AppointmentRepository::class, 'updateStatus');
        $params = $m->getParameters();

        expect($params)->toHaveCount(4);
        expect((string) $params[1]->getType())->toBe(AppointmentStatus::class);
        expect((string) $params[2]->getType())->toBe(AppointmentStatusSource::class);
    });

    it('countByStatusForWeek accepts AppointmentStatus enum', function () {
        $m = new ReflectionMethod(AppointmentRepository::class, 'countByStatusForWeek');
        $params = $m->getParameters();

        $statusParam = collect($params)->first(
            fn (ReflectionParameter $p) => $p->getName() === 'status'
        );

        expect($statusParam)->not->toBeNull();
        expect((string) $statusParam->getType())->toBe(AppointmentStatus::class);
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// AppointmentService
// ═════════════════════════════════════════════════════════════════════════════

describe('AppointmentService', function () {

    // ── Identity ──────────────────────────────────────────────────────────────

    it('exists at the expected namespace', function () {
        expect(class_exists(AppointmentService::class))->toBeTrue();
    });

    it('is a concrete class — not an interface', function () {
        $r = new ReflectionClass(AppointmentService::class);
        expect($r->isInterface())->toBeFalse();
        expect($r->isInstantiable())->toBeTrue();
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

        $r = new ReflectionClass(AppointmentService::class);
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
        $m = new ReflectionMethod(AppointmentService::class, 'create');
        expect((string) $m->getReturnType())->toBe(AppointmentSchedule::class);
    });

    it('update returns AppointmentSchedule', function () {
        $m = new ReflectionMethod(AppointmentService::class, 'update');
        expect((string) $m->getReturnType())->toBe(AppointmentSchedule::class);
    });

    it('confirm returns void', function () {
        $m = new ReflectionMethod(AppointmentService::class, 'confirm');
        expect((string) $m->getReturnType())->toBe('void');
    });

    it('complete returns void', function () {
        $m = new ReflectionMethod(AppointmentService::class, 'complete');
        expect((string) $m->getReturnType())->toBe('void');
    });

    it('cancel returns void', function () {
        $m = new ReflectionMethod(AppointmentService::class, 'cancel');
        expect((string) $m->getReturnType())->toBe('void');
    });

    it('markNoShow returns void', function () {
        $m = new ReflectionMethod(AppointmentService::class, 'markNoShow');
        expect((string) $m->getReturnType())->toBe('void');
    });

    it('delete returns void', function () {
        $m = new ReflectionMethod(AppointmentService::class, 'delete');
        expect((string) $m->getReturnType())->toBe('void');
    });

    it('linkSession returns void', function () {
        $m = new ReflectionMethod(AppointmentService::class, 'linkSession');
        expect((string) $m->getReturnType())->toBe('void');
    });

    // ── Parameter contracts ───────────────────────────────────────────────────

    it('create accepts CreateAppointmentData DTO', function () {
        $m = new ReflectionMethod(AppointmentService::class, 'create');
        $params = $m->getParameters();

        // The second parameter is the optional system actor flag (online booking direct confirm).
        // It must stay optional and default false so every existing caller is unchanged.
        expect($params)->toHaveCount(2);
        expect((string) $params[0]->getType())->toBe(CreateAppointmentData::class);
        expect($params[1]->getName())->toBe('bySystem')
            ->and($params[1]->isOptional())->toBeTrue()
            ->and($params[1]->getDefaultValue())->toBeFalse();
    });

    it('update accepts UpdateAppointmentData DTO and therapistId separately', function () {
        $m = new ReflectionMethod(AppointmentService::class, 'update');
        $params = $m->getParameters();

        expect($params)->toHaveCount(2);
        expect((string) $params[0]->getType())->toBe(UpdateAppointmentData::class);
        expect($params[1]->getName())->toBe('therapistId');
        expect((string) $params[1]->getType())->toBe('int');
    });

    it('every status-transition method takes (int $id, int $therapistId)', function () {
        foreach (['confirm', 'complete', 'cancel', 'markNoShow', 'delete'] as $method) {
            $m = new ReflectionMethod(AppointmentService::class, $method);
            $params = $m->getParameters();

            expect($params)->toHaveCount(2);
            expect((string) $params[0]->getType())->toBe('int');
            expect((string) $params[1]->getType())->toBe('int');
            expect($params[1]->getName())->toBe('therapistId');
        }
    });

    it('linkSession takes (appointmentId, sessionId, therapistId)', function () {
        $m = new ReflectionMethod(AppointmentService::class, 'linkSession');
        $params = $m->getParameters();

        expect($params)->toHaveCount(3);
        expect($params[0]->getName())->toBe('appointmentId');
        expect($params[1]->getName())->toBe('sessionId');
        expect($params[2]->getName())->toBe('therapistId');

        foreach ($params as $p) {
            expect((string) $p->getType())->toBe('int');
        }
    });
});
