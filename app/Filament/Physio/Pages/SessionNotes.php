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
            ['patient' => 'John Anderson', 'date' => 'February 3, 2026', 'duration' => '45 minutes', 'condition' => 'Lower back pain - L4-L5',
                'subjective' => 'Patient reports 40% reduction in pain. Morning stiffness has improved significantly.',
                'objective' => 'ROM: Flexion 70°, Extension 25°. Improved core strength. Straight leg raise negative.',
                'assessment' => 'Progressing well with treatment plan. Core stability improving.',
                'plan' => 'Continue current exercise protocol. Increase resistance training. Schedule follow-up in 4 days.',
                'exercises' => ['Pelvic Tilts', 'Bird Dog', 'Dead Bug'],
                'comments' => 'Patient very motivated. Compliance excellent.',
            ],
        ];

        $docSvg = '<svg style="width:20px;height:20px" class="shrink-0 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>';
        $clockSvg = '<svg style="width:14px;height:14px" class="shrink-0 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>';
        $plusSvg = '<svg style="width:16px;height:16px" class="shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>';

        $html = '<div class="space-y-6">';
        $html .= '<div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-end">';
        $html .= '<button type="button" class="physio-btn-primary">' . $plusSvg . ' Add Session Note</button>';
        $html .= '</div>';

        foreach ($notes as $n) {
            $exChips = implode(' ', array_map(fn ($e) => '<span class="inline-flex items-center rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-medium text-gray-700 dark:bg-gray-700 dark:text-gray-300">' . e($e) . '</span>', $n['exercises']));

            $html .= '<div class="physio-card overflow-hidden">';
            $html .= '<div class="p-6">';

            $html .= '<div class="flex flex-wrap items-start justify-between gap-3 mb-4">';
            $html .= '<div class="flex items-start gap-3">';
            $html .= '<div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-gray-100 dark:bg-gray-700">' . $docSvg . '</div>';
            $html .= '<div>';
            $html .= '<h3 class="font-semibold text-gray-950 dark:text-white">' . e($n['patient']) . '</h3>';
            $html .= '<p class="text-sm text-gray-500 dark:text-gray-400 flex items-center gap-1 mt-0.5">' . $clockSvg . ' ' . e($n['date']) . ' · ' . e($n['duration']) . '</p>';
            $html .= '<span class="mt-2 inline-block physio-badge-scheduled">' . e($n['condition']) . '</span>';
            $html .= '</div></div>';
            $html .= '<button type="button" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700">Edit</button>';
            $html .= '</div>';

            $html .= '<div class="grid gap-3 grid-cols-2">';
            foreach (['Subjective' => 'S', 'Objective' => 'O', 'Assessment' => 'A', 'Plan' => 'P'] as $label => $letter) {
                $key = strtolower($label);
                $badgeColor = in_array($letter, ['A', 'P']) ? 'style="background-color:rgba(76,175,147,0.2);color:#4CAF93"' : 'style="background-color:rgba(32,127,191,0.15);color:#207Fbf"';
                $html .= '<div class="col-span-2 sm:col-span-1 rounded-xl border border-gray-200 bg-gray-50 p-4 dark:border-gray-700 dark:bg-gray-800/50">';
                $html .= '<div class="flex items-center gap-2 mb-2">';
                $html .= '<span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs font-bold" ' . $badgeColor . '>' . $letter . '</span>';
                $html .= '<h4 class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">' . $label . '</h4>';
                $html .= '</div>';
                $html .= '<p class="text-sm text-gray-700 dark:text-gray-300 leading-relaxed">' . e($n[$key]) . '</p>';
                $html .= '</div>';
            }
            $html .= '</div>';

            $html .= '<div class="mt-4 pt-4 border-t border-gray-200 dark:border-gray-700">';
            $html .= '<h4 class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-2">Assigned Exercises</h4>';
            $html .= '<div class="flex flex-wrap gap-2">' . $exChips . '</div>';
            $html .= '</div>';

            $html .= '<div class="mt-4 pt-4 border-t border-gray-200 dark:border-gray-700">';
            $html .= '<h4 class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-2">Comments</h4>';
            $html .= '<p class="text-sm text-gray-600 dark:text-gray-400">' . e($n['comments']) . '</p>';
            $html .= '</div>';

            $html .= '</div></div>';
        }
        $html .= '</div>';

        return $html;
    }
}
