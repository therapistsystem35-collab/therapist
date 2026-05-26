<?php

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
        expect(AppointmentStatus::Confirmed->value)->toBe('confirmed');
        expect(AppointmentStatus::Completed->value)->toBe('completed');
        expect(AppointmentStatus::Cancelled->value)->toBe('cancelled');
        expect(AppointmentStatus::NoShow->value)->toBe('noshow');
    });

    it('does not have a scheduled case', function () {
        expect(AppointmentStatus::tryFrom('scheduled'))->toBeNull();
    });

    it('does not have a rescheduled case', function () {
        expect(AppointmentStatus::tryFrom('rescheduled'))->toBeNull();
    });

    it('can be created from string value', function () {
        expect(AppointmentStatus::from('confirmed'))->toBe(AppointmentStatus::Confirmed);
        expect(AppointmentStatus::from('completed'))->toBe(AppointmentStatus::Completed);
        expect(AppointmentStatus::from('cancelled'))->toBe(AppointmentStatus::Cancelled);
        expect(AppointmentStatus::from('noshow'))->toBe(AppointmentStatus::NoShow);
    });

    it('returns null for unknown value via tryFrom', function () {
        expect(AppointmentStatus::tryFrom('unknown'))->toBeNull();
        expect(AppointmentStatus::tryFrom(''))->toBeNull();
    });

    // ── Labels ────────────────────────────────────────────────────────────

    it('returns correct labels', function () {
        expect(AppointmentStatus::Confirmed->label())->toBe('Confirmed');
        expect(AppointmentStatus::Completed->label())->toBe('Completed');
        expect(AppointmentStatus::Cancelled->label())->toBe('Cancelled');
        expect(AppointmentStatus::NoShow->label())->toBe('No-show');
    });

    it('every status has a non-empty label', function () {
        foreach (AppointmentStatus::cases() as $status) {
            expect($status->label())->toBeString()->not->toBeEmpty();
        }
    });

    // ── Terminal ──────────────────────────────────────────────────────────

    it('confirmed is not terminal', function () {
        expect(AppointmentStatus::Confirmed->isTerminal())->toBeFalse();
    });

    it('completed is terminal', function () {
        expect(AppointmentStatus::Completed->isTerminal())->toBeTrue();
    });

    it('cancelled is terminal', function () {
        expect(AppointmentStatus::Cancelled->isTerminal())->toBeTrue();
    });

    it('noshow is terminal', function () {
        expect(AppointmentStatus::NoShow->isTerminal())->toBeTrue();
    });

    it('only confirmed is non-terminal', function () {
        $nonTerminal = collect(AppointmentStatus::cases())
            ->filter(fn($s) => !$s->isTerminal())
            ->values();

        expect($nonTerminal)->toHaveCount(1);
        expect($nonTerminal[0])->toBe(AppointmentStatus::Confirmed);
    });

    // ── Transitions from confirmed ────────────────────────────────────────

    it('confirmed can transition to completed', function () {
        expect(AppointmentStatus::Confirmed->canTransitionTo(AppointmentStatus::Completed))->toBeTrue();
    });

    it('confirmed can transition to cancelled', function () {
        expect(AppointmentStatus::Confirmed->canTransitionTo(AppointmentStatus::Cancelled))->toBeTrue();
    });

    it('confirmed can transition to noshow', function () {
        expect(AppointmentStatus::Confirmed->canTransitionTo(AppointmentStatus::NoShow))->toBeTrue();
    });

    it('confirmed cannot transition to itself', function () {
        expect(AppointmentStatus::Confirmed->canTransitionTo(AppointmentStatus::Confirmed))->toBeFalse();
    });

    it('confirmed has exactly 3 allowed transitions', function () {
        expect(AppointmentStatus::Confirmed->allowedTransitions())->toHaveCount(3);
    });

    // ── Transitions from terminal statuses ────────────────────────────────

    it('completed cannot transition to anything', function () {
        foreach (AppointmentStatus::cases() as $next) {
            expect(AppointmentStatus::Completed->canTransitionTo($next))->toBeFalse();
        }
    });

    it('cancelled cannot transition to anything', function () {
        foreach (AppointmentStatus::cases() as $next) {
            expect(AppointmentStatus::Cancelled->canTransitionTo($next))->toBeFalse();
        }
    });

    it('noshow cannot transition to anything', function () {
        foreach (AppointmentStatus::cases() as $next) {
            expect(AppointmentStatus::NoShow->canTransitionTo($next))->toBeFalse();
        }
    });

    it('all terminal statuses have empty allowedTransitions', function () {
        foreach ([AppointmentStatus::Completed, AppointmentStatus::Cancelled, AppointmentStatus::NoShow] as $s) {
            expect($s->allowedTransitions())->toBeEmpty();
        }
    });

    // ── Static helpers ────────────────────────────────────────────────────

    it('autoCloseable contains only confirmed', function () {
        $list = AppointmentStatus::autoCloseable();
        expect($list)->toHaveCount(1);
        expect($list[0])->toBe(AppointmentStatus::Confirmed);
    });

    it('active contains only confirmed', function () {
        $list = AppointmentStatus::active();
        expect($list)->toHaveCount(1);
        expect($list[0])->toBe(AppointmentStatus::Confirmed);
    });

    it('values returns all 4 string values', function () {
        $values = AppointmentStatus::values();
        expect($values)->toHaveCount(4);
        expect($values)->toContain('confirmed');
        expect($values)->toContain('completed');
        expect($values)->toContain('cancelled');
        expect($values)->toContain('noshow');
    });

    it('values does not contain scheduled', function () {
        expect(AppointmentStatus::values())->not->toContain('scheduled');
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
