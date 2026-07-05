<?php

declare(strict_types=1);

namespace App\Filament\Physio\Support;

final class DummyPhysioTemplateCatalog
{
    /**
     * @return array<string, array{
     *     key: string,
     *     name: string,
     *     description: string,
     *     icon: string,
     *     icon_tone: string,
     *     question_count: int,
     *     response_count: int,
     *     updated_label: string,
     *     questions: list<array{
     *         order: int,
     *         title: string,
     *         type: string,
     *         type_class: string,
     *         options: list<string>
     *     }>
     * }>
     */
    public static function all(): array
    {
        return [
            'patient-intake' => [
                'key' => 'patient-intake',
                'name' => 'Patient intake',
                'description' => 'Collect demographics, chief complaint, and medical history before the first visit.',
                'icon' => 'clipboard-document-list',
                'icon_tone' => 'primary',
                'question_count' => 8,
                'response_count' => 24,
                'updated_label' => 'Mar 2, 2026',
                'questions' => [
                    [
                        'order' => 1,
                        'title' => 'Patient name',
                        'type' => 'Short text',
                        'type_class' => 'text',
                        'options' => [],
                    ],
                    [
                        'order' => 2,
                        'title' => 'Date of birth',
                        'type' => 'Date',
                        'type_class' => 'text',
                        'options' => [],
                    ],
                    [
                        'order' => 3,
                        'title' => 'Chief complaint',
                        'type' => 'Long text',
                        'type_class' => 'text',
                        'options' => [],
                    ],
                    [
                        'order' => 4,
                        'title' => 'Pain level today',
                        'type' => 'Scale (1–10)',
                        'type_class' => 'special',
                        'options' => [],
                    ],
                ],
            ],
            'pain-assessment-vas' => [
                'key' => 'pain-assessment-vas',
                'name' => 'Pain assessment (VAS)',
                'description' => 'Numeric pain scale plus aggravating and relieving factors for follow-ups.',
                'icon' => 'chart-bar',
                'icon_tone' => 'success',
                'question_count' => 5,
                'response_count' => 41,
                'updated_label' => 'Feb 18, 2026',
                'questions' => [
                    [
                        'order' => 1,
                        'title' => 'Current pain intensity',
                        'type' => 'Scale (1–10)',
                        'type_class' => 'special',
                        'options' => [],
                    ],
                    [
                        'order' => 2,
                        'title' => 'Pain location',
                        'type' => 'Multiple choice',
                        'type_class' => '',
                        'options' => ['Shoulder', 'Back', 'Knee', 'Neck'],
                    ],
                    [
                        'order' => 3,
                        'title' => 'Aggravating factors',
                        'type' => 'Long text',
                        'type_class' => 'text',
                        'options' => [],
                    ],
                ],
            ],
            'discharge-summary' => [
                'key' => 'discharge-summary',
                'name' => 'Discharge summary',
                'description' => 'Structured wrap-up with goals met, home program, and next steps.',
                'icon' => 'document-check',
                'icon_tone' => 'accent',
                'question_count' => 6,
                'response_count' => 12,
                'updated_label' => 'Jan 7, 2026',
                'questions' => [
                    [
                        'order' => 1,
                        'title' => 'Goals achieved',
                        'type' => 'Long text',
                        'type_class' => 'text',
                        'options' => [],
                    ],
                    [
                        'order' => 2,
                        'title' => 'Home exercise adherence',
                        'type' => 'Multiple choice',
                        'type_class' => '',
                        'options' => ['Excellent', 'Fair', 'Poor'],
                    ],
                    [
                        'order' => 3,
                        'title' => 'Follow-up recommended',
                        'type' => 'Yes / No',
                        'type_class' => 'special',
                        'options' => [],
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array{
     *     key: string,
     *     name: string,
     *     description: string,
     *     icon: string,
     *     icon_tone: string,
     *     question_count: int,
     *     response_count: int,
     *     updated_label: string,
     *     questions: list<array{
     *         order: int,
     *         title: string,
     *         type: string,
     *         type_class: string,
     *         options: list<string>
     *     }>
     * }|null
     */
    public static function find(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    public static function defaultKey(): string
    {
        return 'patient-intake';
    }
}
