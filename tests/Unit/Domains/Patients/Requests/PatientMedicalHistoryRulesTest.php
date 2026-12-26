<?php

declare(strict_types=1);

use App\Domains\Patients\Requests\MedicationHistoryRecordRules;
use App\Domains\Patients\Requests\PatientDocumentRecordRules;
use App\Domains\Patients\Requests\PatientSleepPatternRules;
use App\Domains\Patients\Requests\RehabilitationRecordRules;
use App\Domains\Patients\Requests\SurgicalHistoryRecordRules;

it('provides rehabilitation rules and messages', function (): void {
    $rules = RehabilitationRecordRules::rules();
    expect($rules)->toHaveKeys(['condition', 'treatment_type', 'duration', 'clinic', 'rehab_notes'])
        ->and($rules['condition'])->toContain('required');

    expect(RehabilitationRecordRules::messages()['condition.required'])->toBe('Condition is required.');
});

it('provides surgical history rules and messages', function (): void {
    $rules = SurgicalHistoryRecordRules::rules();
    expect($rules)->toHaveKeys(['surgery_name', 'surgery_date', 'hospital', 'surgeon', 'surgical_notes'])
        ->and($rules['surgery_name'])->toContain('required');

    expect(SurgicalHistoryRecordRules::messages()['surgery_name.required'])->toBe('Surgery name is required.');
});

it('provides medication history rules and messages', function (): void {
    $withoutStart = MedicationHistoryRecordRules::rules(null);
    expect($withoutStart)->toHaveKeys(['name', 'dosage', 'frequency', 'start_date', 'end_date'])
        ->and($withoutStart['name'])->toContain('required');

    expect(MedicationHistoryRecordRules::rules('2026-01-01')['end_date'])->not->toBeEmpty();

    expect($withoutStart['start_date'])->toContain('before_or_equal:today')
        ->and($withoutStart['end_date'])->not->toContain('before_or_equal:today');

    expect(MedicationHistoryRecordRules::messages()['start_date.before_or_equal'])->toBe('Start date cannot be in the future.');
    expect(MedicationHistoryRecordRules::messages()['end_date.after_or_equal'])->toBe('End date must be on or after the start date.');
});

it('provides patient document upload and edit rules and messages', function (): void {
    $upload = PatientDocumentRecordRules::uploadRules();
    expect($upload)->toHaveKeys(['uploadFile', 'uploadCategory'])
        ->and($upload['uploadFile'])->toContain('required');

    $edit = PatientDocumentRecordRules::editRules();
    expect($edit)->toHaveKeys(['editFileName', 'editCategory'])
        ->and($edit['editFileName'])->toContain('required');

    expect(PatientDocumentRecordRules::uploadMessages()['uploadFile.required'])->toBe('Please choose a file to upload.')
        ->and(PatientDocumentRecordRules::editMessages()['editFileName.required'])->toBe('File name cannot be empty.');
});

it('provides patient sleep pattern rules and messages', function (): void {
    $rules = PatientSleepPatternRules::rules();
    expect($rules)->toHaveKey('sleep_pattern');

    $messages = PatientSleepPatternRules::messages();
    expect($messages['sleep_pattern.max'])->toContain('5000');
});
