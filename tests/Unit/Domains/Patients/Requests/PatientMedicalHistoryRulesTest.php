<?php

declare(strict_types=1);

use App\Domains\Patients\Requests\MedicationHistoryRecordRules;
use App\Domains\Patients\Requests\PatientDocumentRecordRules;
use App\Domains\Patients\Requests\PatientSleepPatternRules;
use App\Domains\Patients\Requests\RehabilitationRecordRules;
use App\Domains\Patients\Requests\SurgicalHistoryRecordRules;

it('provides rehabilitation store and update rules and messages', function (): void {
    $store = RehabilitationRecordRules::storeRules();
    expect($store)->toHaveKeys(['form_condition', 'form_treatment_type', 'form_duration', 'form_clinic', 'form_rehab_notes'])
        ->and($store['form_condition'])->toContain('required');

    $update = RehabilitationRecordRules::updateRules();
    expect($update)->toHaveKeys(['editForm_condition', 'editForm_treatment_type', 'editForm_duration', 'editForm_clinic', 'editForm_rehab_notes'])
        ->and($update['editForm_condition'])->toContain('required');

    $messages = RehabilitationRecordRules::messages();
    expect($messages['form_condition.required'])->toBe('Condition is required.');
});

it('provides surgical history store and update rules and messages', function (): void {
    $store = SurgicalHistoryRecordRules::storeRules();
    expect($store)->toHaveKeys(['form_surgery_name', 'form_surgery_date', 'form_hospital', 'form_surgeon', 'form_surgical_notes'])
        ->and($store['form_surgery_name'])->toContain('required');

    $update = SurgicalHistoryRecordRules::updateRules();
    expect($update)->toHaveKeys(['editForm_surgery_name', 'editForm_surgery_date', 'editForm_hospital', 'editForm_surgeon', 'editForm_surgical_notes'])
        ->and($update['editForm_surgery_name'])->toContain('required');

    $messages = SurgicalHistoryRecordRules::messages();
    expect($messages['form_surgery_name.required'])->toBe('Surgery name is required.');
});

it('provides medication history store and update rules and messages', function (): void {
    $storeWithoutStart = MedicationHistoryRecordRules::storeRules(null);
    expect($storeWithoutStart)->toHaveKeys(['medForm_name', 'medForm_dosage', 'medForm_frequency', 'medForm_start_date', 'medForm_end_date'])
        ->and($storeWithoutStart['medForm_name'])->toContain('required');

    $storeWithStart = MedicationHistoryRecordRules::storeRules('2026-01-01');
    expect($storeWithStart['medForm_end_date'])->not->toBeEmpty();

    $update = MedicationHistoryRecordRules::updateRules('2026-01-01');
    expect($update)->toHaveKeys(['medEditForm_name', 'medEditForm_dosage', 'medEditForm_frequency', 'medEditForm_start_date', 'medEditForm_end_date'])
        ->and($update['medEditForm_name'])->toContain('required');

    $messages = MedicationHistoryRecordRules::messages();
    expect($messages['medForm_end_date.after_or_equal'])->toBe('End date must be on or after the start date.');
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
    expect($rules)->toHaveKey('sleepPatternForm');

    $messages = PatientSleepPatternRules::messages();
    expect($messages['sleepPatternForm.max'])->toContain('5000');
});
