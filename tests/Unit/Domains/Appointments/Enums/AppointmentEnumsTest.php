<?php

use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;

// ═════════════════════════════════════════════════════════════════════════════
// AppointmentStatus — 4 statuses only
// ═════════════════════════════════════════════════════════════════════════════

describe('AppointmentStatus', function () {

    // ── Backed values ─────────────────────────────────────────────────────

    it('has exactly 4 cases', function () {
        expect(AppointmentStatus::cases())->toHaveCount(4);
    });

    it('has correct backed string values', function () {
        expect(AppointmentStatus::Scheduled->value)->toBe('scheduled');
        expect(AppointmentStatus::Completed->value)->toBe('completed');
        expect(AppointmentStatus::Cancelled->value)->toBe('cancelled');
        expect(AppointmentStatus::Missed->value)->toBe('missed');
    });

    it('does not have a confirmed case', function () {
        expect(AppointmentStatus::tryFrom('confirmed'))->toBeNull();
    });

    it('does not have a noshow case', function () {
        expect(AppointmentStatus::tryFrom('noshow'))->toBeNull();
    });

    it('does not have a rescheduled case', function () {
        expect(AppointmentStatus::tryFrom('rescheduled'))->toBeNull();
    });

    it('can be created from string value', function () {
        expect(AppointmentStatus::from('scheduled'))->toBe(AppointmentStatus::Scheduled);
        expect(AppointmentStatus::from('completed'))->toBe(AppointmentStatus::Completed);
        expect(AppointmentStatus::from('cancelled'))->toBe(AppointmentStatus::Cancelled);
        expect(AppointmentStatus::from('missed'))->toBe(AppointmentStatus::Missed);
    });

    it('returns null for unknown value via tryFrom', function () {
        expect(AppointmentStatus::tryFrom('unknown'))->toBeNull();
        expect(AppointmentStatus::tryFrom(''))->toBeNull();
    });

    // ── Labels ────────────────────────────────────────────────────────────

    it('returns correct labels', function () {
        expect(AppointmentStatus::Scheduled->label())->toBe('Scheduled');
        expect(AppointmentStatus::Completed->label())->toBe('Completed');
        expect(AppointmentStatus::Cancelled->label())->toBe('Cancelled');
        expect(AppointmentStatus::Missed->label())->toBe('Missed');
    });

    it('every status has a non-empty label', function () {
        foreach (AppointmentStatus::cases() as $status) {
            expect($status->label())->toBeString()->not->toBeEmpty();
        }
    });

    // ── Terminal ──────────────────────────────────────────────────────────
    //
    // Round 2 made every status reversible by the therapist: there is no
    // longer such a thing as a terminal status. The enum still exposes
    // isTerminal() so call sites can stay generic (Blade buttons, model
    // delegation), but every case now returns false.

    it('no status is terminal — every case is reversible by the therapist', function () {
        foreach (AppointmentStatus::cases() as $status) {
            expect($status->isTerminal())->toBeFalse();
        }
    });

    // ── Transitions from scheduled ────────────────────────────────────────

    it('scheduled can transition to completed', function () {
        expect(AppointmentStatus::Scheduled->canTransitionTo(AppointmentStatus::Completed))->toBeTrue();
    });

    it('scheduled can transition to cancelled', function () {
        expect(AppointmentStatus::Scheduled->canTransitionTo(AppointmentStatus::Cancelled))->toBeTrue();
    });

    it('scheduled can transition to missed', function () {
        expect(AppointmentStatus::Scheduled->canTransitionTo(AppointmentStatus::Missed))->toBeTrue();
    });

    it('scheduled cannot transition to itself', function () {
        expect(AppointmentStatus::Scheduled->canTransitionTo(AppointmentStatus::Scheduled))->toBeFalse();
    });

    it('scheduled has exactly 3 allowed transitions', function () {
        expect(AppointmentStatus::Scheduled->allowedTransitions())->toHaveCount(3);
    });

    // ── Bidirectional transitions (Round 2) ────────────────────────────────
    //
    // The previous model treated Completed/Cancelled/Missed as one-way
    // sinks. Therapists hit too many "I clicked the wrong status" cases,
    // so every closed status can now move back to Scheduled (and Completed
    // can also flip to Cancelled/Missed without going through Scheduled).
    // The single rule that is still enforced: a status cannot transition
    // to itself.

    it('completed can transition back to scheduled', function () {
        expect(AppointmentStatus::Completed->canTransitionTo(AppointmentStatus::Scheduled))->toBeTrue();
    });

    it('completed can flip directly to cancelled', function () {
        expect(AppointmentStatus::Completed->canTransitionTo(AppointmentStatus::Cancelled))->toBeTrue();
    });

    it('completed can flip directly to missed', function () {
        expect(AppointmentStatus::Completed->canTransitionTo(AppointmentStatus::Missed))->toBeTrue();
    });

    it('completed cannot transition to itself', function () {
        expect(AppointmentStatus::Completed->canTransitionTo(AppointmentStatus::Completed))->toBeFalse();
    });

    it('cancelled can transition back to scheduled', function () {
        expect(AppointmentStatus::Cancelled->canTransitionTo(AppointmentStatus::Scheduled))->toBeTrue();
    });

    it('cancelled cannot transition to itself', function () {
        expect(AppointmentStatus::Cancelled->canTransitionTo(AppointmentStatus::Cancelled))->toBeFalse();
    });

    it('cancelled can flip directly to completed and missed', function () {
        expect(AppointmentStatus::Cancelled->canTransitionTo(AppointmentStatus::Completed))->toBeTrue();
        expect(AppointmentStatus::Cancelled->canTransitionTo(AppointmentStatus::Missed))->toBeTrue();
        expect(AppointmentStatus::Cancelled->allowedTransitions())->toHaveCount(3);
    });

    it('missed can transition back to scheduled', function () {
        expect(AppointmentStatus::Missed->canTransitionTo(AppointmentStatus::Scheduled))->toBeTrue();
    });

    it('missed cannot transition to itself', function () {
        expect(AppointmentStatus::Missed->canTransitionTo(AppointmentStatus::Missed))->toBeFalse();
    });

    it('missed can flip directly to completed and cancelled', function () {
        expect(AppointmentStatus::Missed->canTransitionTo(AppointmentStatus::Completed))->toBeTrue();
        expect(AppointmentStatus::Missed->canTransitionTo(AppointmentStatus::Cancelled))->toBeTrue();
        expect(AppointmentStatus::Missed->allowedTransitions())->toHaveCount(3);
    });

    it('every status has at least one allowed transition', function () {
        foreach (AppointmentStatus::cases() as $status) {
            expect($status->allowedTransitions())->not->toBeEmpty();
        }
    });

    // ── Static helpers ────────────────────────────────────────────────────

    it('autoCloseable contains only scheduled', function () {
        $list = AppointmentStatus::autoCloseable();
        expect($list)->toHaveCount(1);
        expect($list[0])->toBe(AppointmentStatus::Scheduled);
    });

    it('active contains only scheduled', function () {
        $list = AppointmentStatus::active();
        expect($list)->toHaveCount(1);
        expect($list[0])->toBe(AppointmentStatus::Scheduled);
    });

    it('values returns all 4 string values', function () {
        $values = AppointmentStatus::values();
        expect($values)->toHaveCount(4);
        expect($values)->toContain('scheduled');
        expect($values)->toContain('completed');
        expect($values)->toContain('cancelled');
        expect($values)->toContain('missed');
    });

    it('values does not contain confirmed', function () {
        expect(AppointmentStatus::values())->not->toContain('confirmed');
    });

    it('values does not contain noshow', function () {
        expect(AppointmentStatus::values())->not->toContain('noshow');
    });

    it('values does not contain rescheduled', function () {
        expect(AppointmentStatus::values())->not->toContain('rescheduled');
    });

    it('values returns only strings', function () {
        foreach (AppointmentStatus::values() as $v) {
            expect($v)->toBeString();
        }
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// AppointmentType — 4 types
// ═════════════════════════════════════════════════════════════════════════════

describe('AppointmentType', function () {

    // ── Backed values ─────────────────────────────────────────────────────

    it('has exactly 4 cases', function () {
        expect(AppointmentType::cases())->toHaveCount(4);
    });

    it('has correct backed string values', function () {
        expect(AppointmentType::Initial->value)->toBe('initial');
        expect(AppointmentType::FollowUp->value)->toBe('followup');
        expect(AppointmentType::ReAssessment->value)->toBe('reassessment');
        expect(AppointmentType::Discharge->value)->toBe('discharge');
    });

    it('can be created from string value', function () {
        expect(AppointmentType::from('initial'))->toBe(AppointmentType::Initial);
        expect(AppointmentType::from('followup'))->toBe(AppointmentType::FollowUp);
        expect(AppointmentType::from('reassessment'))->toBe(AppointmentType::ReAssessment);
        expect(AppointmentType::from('discharge'))->toBe(AppointmentType::Discharge);
    });

    it('returns null for unknown value via tryFrom', function () {
        expect(AppointmentType::tryFrom('unknown'))->toBeNull();
        expect(AppointmentType::tryFrom('follow-up'))->toBeNull();
        expect(AppointmentType::tryFrom('scheduled'))->toBeNull();
    });

    // ── Labels ────────────────────────────────────────────────────────────

    it('returns correct labels', function () {
        expect(AppointmentType::Initial->label())->toBe('Initial');
        expect(AppointmentType::FollowUp->label())->toBe('Follow-up');
        expect(AppointmentType::ReAssessment->label())->toBe('Re-assessment');
        expect(AppointmentType::Discharge->label())->toBe('Discharge');
    });

    it('every type has a non-empty label', function () {
        foreach (AppointmentType::cases() as $type) {
            expect($type->label())->toBeString()->not->toBeEmpty();
        }
    });

    // ── Static helpers ────────────────────────────────────────────────────

    it('values returns all 4 string values', function () {
        $values = AppointmentType::values();
        expect($values)->toHaveCount(4);
        expect($values)->toContain('initial');
        expect($values)->toContain('followup');
        expect($values)->toContain('reassessment');
        expect($values)->toContain('discharge');
    });

    it('options returns associative array of value to label', function () {
        $options = AppointmentType::options();
        expect($options)->toBeArray();
        expect($options)->toHaveCount(4);
        expect($options['initial'])->toBe('Initial');
        expect($options['followup'])->toBe('Follow-up');
        expect($options['reassessment'])->toBe('Re-assessment');
        expect($options['discharge'])->toBe('Discharge');
    });

    it('options keys are the enum values', function () {
        $options = AppointmentType::options();
        foreach (AppointmentType::cases() as $type) {
            expect($options)->toHaveKey($type->value);
        }
    });

    it('options values are the enum labels', function () {
        $options = AppointmentType::options();
        foreach (AppointmentType::cases() as $type) {
            expect($options[$type->value])->toBe($type->label());
        }
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// AppointmentLocationType — 2 types (Clinic / Private)
// ═════════════════════════════════════════════════════════════════════════════

describe('AppointmentLocationType', function () {

    // ── Backed values ─────────────────────────────────────────────────────

    it('has exactly 2 cases', function () {
        expect(AppointmentLocationType::cases())->toHaveCount(2);
    });

    it('has correct backed string values', function () {
        expect(AppointmentLocationType::Clinic->value)->toBe('clinic');
        expect(AppointmentLocationType::Private->value)->toBe('private');
    });

    it('can be created from string value', function () {
        expect(AppointmentLocationType::from('clinic'))->toBe(AppointmentLocationType::Clinic);
        expect(AppointmentLocationType::from('private'))->toBe(AppointmentLocationType::Private);
    });

    it('returns null for unknown value via tryFrom', function () {
        expect(AppointmentLocationType::tryFrom('unknown'))->toBeNull();
        expect(AppointmentLocationType::tryFrom('home'))->toBeNull();
        expect(AppointmentLocationType::tryFrom(''))->toBeNull();
    });

    // ── Labels ────────────────────────────────────────────────────────────

    it('returns correct labels', function () {
        expect(AppointmentLocationType::Clinic->label())->toBe('Clinic');
        expect(AppointmentLocationType::Private->label())->toBe('Private');
    });

    it('every location type has a non-empty label', function () {
        foreach (AppointmentLocationType::cases() as $location) {
            expect($location->label())->toBeString()->not->toBeEmpty();
        }
    });

    // ── Static helpers ────────────────────────────────────────────────────

    it('values returns both string values', function () {
        $values = AppointmentLocationType::values();
        expect($values)->toHaveCount(2);
        expect($values)->toContain('clinic');
        expect($values)->toContain('private');
    });

    it('options returns associative array of value to label', function () {
        $options = AppointmentLocationType::options();
        expect($options)->toBeArray();
        expect($options)->toHaveCount(2);
        expect($options['clinic'])->toBe('Clinic');
        expect($options['private'])->toBe('Private');
    });

    it('options keys are the enum values', function () {
        $options = AppointmentLocationType::options();
        foreach (AppointmentLocationType::cases() as $location) {
            expect($options)->toHaveKey($location->value);
        }
    });

    it('options values are the enum labels', function () {
        $options = AppointmentLocationType::options();
        foreach (AppointmentLocationType::cases() as $location) {
            expect($options[$location->value])->toBe($location->label());
        }
    });
});
