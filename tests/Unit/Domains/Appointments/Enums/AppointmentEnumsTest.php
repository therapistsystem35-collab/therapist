<?php

use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;

// ═════════════════════════════════════════════════════════════════════════════
// AppointmentStatus — 4 statuses only
// ═════════════════════════════════════════════════════════════════════════════

describe('AppointmentStatus', function () {

    it('returns correct labels', function () {
        expect(AppointmentStatus::Scheduled->label())->toBe('Scheduled');
        expect(AppointmentStatus::Completed->label())->toBe('Completed');
        expect(AppointmentStatus::Cancelled->label())->toBe('Cancelled');
        expect(AppointmentStatus::Missed->label())->toBe('Missed');
    });

    // Round 2 made every status reversible by the therapist: there is no
    // longer such a thing as a terminal status. The enum still exposes
    // isTerminal() so call sites can stay generic, but every case now returns false.
    it('no status is terminal — every case is reversible by the therapist', function () {
        foreach (AppointmentStatus::cases() as $status) {
            expect($status->isTerminal())->toBeFalse();
        }
    });

    // Every status can move to every other status; the single rule still
    // enforced is that a status cannot transition to itself.
    it('allows every transition except to itself', function (AppointmentStatus $from) {
        foreach (AppointmentStatus::cases() as $to) {
            expect($from->canTransitionTo($to))->toBe($from !== $to);
        }

        expect($from->allowedTransitions())->toHaveCount(3);
    })->with(AppointmentStatus::cases());

    it('autoCloseable and active contain only scheduled', function () {
        expect(AppointmentStatus::autoCloseable())->toBe([AppointmentStatus::Scheduled]);
        expect(AppointmentStatus::active())->toBe([AppointmentStatus::Scheduled]);
    });

    it('values returns the four stored statuses', function () {
        expect(AppointmentStatus::values())->toBe(['scheduled', 'completed', 'cancelled', 'missed']);
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// AppointmentType — 4 types
// ═════════════════════════════════════════════════════════════════════════════

describe('AppointmentType', function () {

    it('options maps every value to its label', function () {
        expect(AppointmentType::options())->toBe([
            'initial' => 'Initial',
            'followup' => 'Follow-up',
            'reassessment' => 'Re-assessment',
            'discharge' => 'Discharge',
        ]);
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// AppointmentLocationType — 2 types (Clinic / Private)
// ═════════════════════════════════════════════════════════════════════════════

describe('AppointmentLocationType', function () {

    it('options maps every value to its label', function () {
        expect(AppointmentLocationType::options())->toBe([
            'clinic' => 'Clinic',
            'private' => 'Private',
        ]);
    });
});
