<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Requests;

use App\Core\Storage\DocumentUploadRules;
use App\Domains\Exercises\Support\AdminExerciseCreater;
use App\Domains\Exercises\Support\ExerciseDocumentCap;

/**
 * Request rules of the admin and physio exercise API (lists, writes, attachments, usage, visibility).
 * The exercise form fields themselves come from {@see ExerciseFormRules}.
 */
final class ExerciseLibraryRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function adminList(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'search' => ['sometimes', 'nullable', 'string', 'max:200'],
            'body_area' => ['sometimes', 'nullable', 'string', 'max:255'],
            'difficulty' => ['sometimes', 'nullable', 'string', 'max:255'],
            'active_status' => ['sometimes', 'string', 'in:all,active,inactive'],
            'default_filter' => ['sometimes', 'string', 'in:all,default,custom'],
        ];
    }

    /**
     * Admin create / update; `$storedChoices` keeps an off-catalog value of the edited row valid.
     *
     * @param  array<string, mixed>  $storedChoices
     * @return array<string, list<mixed>>
     */
    public static function adminWrite(array $storedChoices, bool $forUpdate): array
    {
        return array_merge(
            ExerciseFormRules::adminPayloadRules($storedChoices),
            AdminExerciseCreater::rules($forUpdate),
        );
    }

    /**
     * Physio create: the form fields plus up to {@see ExerciseDocumentCap::MAX_FILES_PER_EXERCISE} attachments.
     *
     * @return array<string, list<mixed>>
     */
    public static function physioCreate(): array
    {
        return array_merge(ExerciseFormRules::physioPayloadRules(), [
            'documents' => ['nullable', 'array', 'max:'.ExerciseDocumentCap::MAX_FILES_PER_EXERCISE],
            'documents.*' => DocumentUploadRules::file(required: false),
        ]);
    }

    /**
     * @param  array<string, mixed>  $storedChoices
     * @return array<string, list<mixed>>
     */
    public static function physioUpdate(array $storedChoices): array
    {
        return ExerciseFormRules::physioPayloadRules($storedChoices);
    }

    /**
     * @return array<string, string>
     */
    public static function physioMessages(): array
    {
        $messages = [];

        foreach (ExerciseFormRules::messages('exercise') as $key => $message) {
            $messages[substr($key, strlen('exercise.'))] = $message;
        }

        $messages['documents.max'] = 'You can attach at most '.ExerciseDocumentCap::MAX_FILES_PER_EXERCISE.' files.';

        return [...$messages, ...DocumentUploadRules::fileMessages('documents.*')];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function document(): array
    {
        return ['file' => DocumentUploadRules::file()];
    }

    /**
     * @return array<string, string>
     */
    public static function documentMessages(): array
    {
        return DocumentUploadRules::fileMessages('file');
    }

    /**
     * @return array<string, list<string>>
     */
    public static function adminUsage(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'search' => ['sometimes', 'nullable', 'string', 'max:200'],
            'therapist_id' => ['sometimes', 'nullable', 'string'],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function physioUsage(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'search' => ['sometimes', 'nullable', 'string', 'max:200'],
            'patient_id' => ['sometimes', 'nullable', 'string'],
            'injury_id' => ['sometimes', 'nullable', 'string'],
            'date_preset' => ['sometimes', 'nullable', 'string', 'max:20'],
            'date_from' => ['sometimes', 'nullable', 'date'],
            'date_to' => ['sometimes', 'nullable', 'date'],
        ];
    }

    /**
     * One exercise, or every exercise matching the list filters.
     *
     * @return array<string, list<string>>
     */
    public static function visibility(): array
    {
        return ['is_active' => ['required', 'boolean']];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function visibilityMany(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['required', 'string'],
            'is_active' => ['required', 'boolean'],
        ];
    }
}
