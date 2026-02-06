<?php

namespace App\Filament\Physio\Pages;

use Filament\Pages\Page;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class SessionNotes extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?string $navigationLabel = 'Session Notes';

    protected static ?int $navigationSort = 3;

    public function getTitle(): string
    {
        return 'Session Notes';
    }

    public function getSubheading(): ?string
    {
        return 'Document patient sessions using SOAP format';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->schema([
                    Html::make(fn () => $this->getSessionNotesHtml()),
                ]),
        ]);
    }

    protected function getSessionNotesHtml(): string
    {
        $notes = [
            ['patient' => 'John Anderson', 'date' => 'Feb 5, 2026', 'duration' => '45 min', 'condition' => 'Lower back pain',
                'subjective' => 'Patient reports reduced pain when sitting for extended periods. Some stiffness in the morning.',
                'objective' => 'ROM improved: flexion 85°, extension 15°. Strength 4/5 in lumbar extensors.',
                'assessment' => 'Good progress. Patient responding well to manual therapy and core exercises.',
                'plan' => 'Continue current protocol. Add progressive loading for core stability.',
                'exercises' => ['Bird Dog', 'Dead Bug', 'Cat-Cow Stretch'],
            ],
            ['patient' => 'Sarah Miller', 'date' => 'Feb 4, 2026', 'duration' => '60 min', 'condition' => 'Knee rehabilitation',
                'subjective' => 'Patient reports increased confidence with stairs. Mild swelling after activity.',
                'objective' => 'Single-leg balance 45 seconds. Step-down test improved. Gait pattern normalized.',
                'assessment' => 'Post-op rehab progressing as expected. Ready for advanced functional exercises.',
                'plan' => 'Introduce light jogging protocol. Continue strength and balance work.',
                'exercises' => ['Squats', 'Step-ups', 'Balance board'],
            ],
        ];

        $html = '';
        foreach ($notes as $n) {
            $exTags = implode('', array_map(fn ($e) => '<span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium" style="background-color:rgba(32,127,191,0.15);color:#207Fbf">' . e($e) . '</span>', $n['exercises']));

            $html .= '<div class="physio-card overflow-hidden mb-6">';
            $html .= '<div class="p-6">';
            $html .= '<div class="flex flex-wrap items-center justify-between gap-4 mb-4">';
            $html .= '<div>';
            $html .= '<h3 class="font-semibold text-gray-950 dark:text-white">' . e($n['patient']) . '</h3>';
            $html .= '<p class="text-sm text-gray-500 dark:text-gray-400">' . e($n['date']) . ' · ' . e($n['duration']) . '</p>';
            $html .= '<span class="mt-1 inline-block physio-badge-active">' . e($n['condition']) . '</span>';
            $html .= '</div>';
            $html .= '<button type="button" class="physio-btn-outline">Edit</button>';
            $html .= '</div>';

            $html .= '<div class="grid gap-4 sm:grid-cols-2 mt-4">';
            $html .= '<div class="rounded-lg border border-gray-200 bg-gray-50 p-4 dark:border-gray-700 dark:bg-gray-800">';
            $html .= '<h4 class="text-xs font-semibold uppercase text-gray-500 dark:text-gray-400 mb-2">Subjective</h4>';
            $html .= '<p class="text-sm text-gray-700 dark:text-gray-300">' . e($n['subjective']) . '</p>';
            $html .= '</div>';
            $html .= '<div class="rounded-lg border border-gray-200 bg-gray-50 p-4 dark:border-gray-700 dark:bg-gray-800">';
            $html .= '<h4 class="text-xs font-semibold uppercase text-gray-500 dark:text-gray-400 mb-2">Objective</h4>';
            $html .= '<p class="text-sm text-gray-700 dark:text-gray-300">' . e($n['objective']) . '</p>';
            $html .= '</div>';
            $html .= '<div class="rounded-lg border border-gray-200 bg-gray-50 p-4 dark:border-gray-700 dark:bg-gray-800">';
            $html .= '<h4 class="text-xs font-semibold uppercase text-gray-500 dark:text-gray-400 mb-2">Assessment</h4>';
            $html .= '<p class="text-sm text-gray-700 dark:text-gray-300">' . e($n['assessment']) . '</p>';
            $html .= '</div>';
            $html .= '<div class="rounded-lg border border-gray-200 bg-gray-50 p-4 dark:border-gray-700 dark:bg-gray-800">';
            $html .= '<h4 class="text-xs font-semibold uppercase text-gray-500 dark:text-gray-400 mb-2">Plan</h4>';
            $html .= '<p class="text-sm text-gray-700 dark:text-gray-300">' . e($n['plan']) . '</p>';
            $html .= '</div>';
            $html .= '</div>';

            $html .= '<div class="mt-4">';
            $html .= '<h4 class="text-xs font-semibold uppercase text-gray-500 dark:text-gray-400 mb-2">Assigned Exercises</h4>';
            $html .= '<div class="flex flex-wrap gap-2">' . $exTags . '</div>';
            $html .= '</div>';

            $html .= '<div class="mt-4 pt-4 border-t border-gray-200 dark:border-gray-700">';
            $html .= '<h4 class="text-xs font-semibold uppercase text-gray-500 dark:text-gray-400 mb-2">Comments</h4>';
            $html .= '<p class="text-sm text-gray-500 dark:text-gray-400 italic">No additional comments.</p>';
            $html .= '</div>';

            $html .= '</div></div>';
        }

        return $html;
    }
}
