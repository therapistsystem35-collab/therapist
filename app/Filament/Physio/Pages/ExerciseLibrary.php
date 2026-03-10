<?php

namespace App\Filament\Physio\Pages;

use Filament\Pages\Page;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ExerciseLibrary extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-book-open';

    protected static ?string $navigationLabel = 'Exercise Library';

    protected static ?int $navigationSort = 4;

    public function getTitle(): string
    {
        return 'Exercise & Treatment Library';
    }

    public function getSubheading(): ?string
    {
        return 'Browse and assign exercises to patients';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->schema([
                    Html::make(fn () => $this->getExerciseLibraryHtml()),
                ]),
        ]);
    }

    protected function getExerciseLibraryHtml(): string
    {
        $iconSvg = '<svg style="width:24px;height:24px" class="shrink-0 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"/></svg>';
        $searchSvg = '<svg style="width:18px;height:18px" class="shrink-0 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>';

        $exercises = [
            ['name' => 'Pelvic Tilts', 'description' => 'Lie on back, knees bent. Gently tilt pelvis upward, flattening lower back against floor.', 'protocol' => '3 sets × 15 reps', 'category' => 'Mobility'],
            ['name' => 'Bird Dog', 'description' => 'Quadruped exercise targeting core stability and spinal extension.', 'protocol' => '3 sets × 10 reps', 'category' => 'Strength'],
            ['name' => 'Dead Bug', 'description' => 'Supine exercise for core control and anti-extension.', 'protocol' => '3 sets × 12 reps', 'category' => 'Strength'],
            ['name' => 'Cat-Cow Stretch', 'description' => 'Gentle spinal mobility exercise for flexion and extension.', 'protocol' => '2 sets × 8 reps', 'category' => 'Flexibility'],
            ['name' => 'Single-Leg Balance', 'description' => 'Proprioceptive and balance training.', 'protocol' => '30 sec × 3 each leg', 'category' => 'Balance'],
        ];

        $tabs = ['All', 'Mobility', 'Strength', 'Balance', 'Flexibility', 'Cardio'];
        $tabHtml = '';
        foreach ($tabs as $i => $tab) {
            $active = $i === 0 ? 'bg-gray-200 text-gray-900 dark:bg-gray-700 dark:text-white' : 'text-gray-600 hover:text-gray-900 dark:text-gray-400 dark:hover:text-white';
            $tabHtml .= '<button type="button" class="rounded-lg px-4 py-2 text-sm font-medium transition-colors ' . $active . '">' . e($tab) . '</button>';
        }

        $catStyles = [
            'Mobility' => 'physio-badge-scheduled',
            'Strength' => 'physio-badge-active',
            'Balance' => 'physio-badge-missed',
            'Flexibility' => 'physio-badge-active',
            'Cardio' => 'physio-badge-missed',
        ];

        $cards = '';
        foreach ($exercises as $e) {
            $catClass = $catStyles[$e['category']] ?? 'physio-badge-scheduled';
            $cards .= '<div class="physio-card physio-exercise-card overflow-hidden">';
            $cards .= '<div class="p-6 flex flex-col">';
            $cards .= '<div class="flex items-start justify-between gap-3 mb-3">';
            $cards .= '<div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-gray-100 dark:bg-gray-700">' . $iconSvg . '</div>';
            $cards .= '<span class="' . $catClass . '">' . e($e['category']) . '</span>';
            $cards .= '</div>';
            $cards .= '<h3 class="font-semibold text-gray-950 dark:text-white">' . e($e['name']) . '</h3>';
            $cards .= '<p class="mt-2 text-sm text-gray-600 dark:text-gray-400 leading-relaxed">' . e($e['description']) . '</p>';
            $cards .= '<p class="mt-3 text-sm font-semibold text-gray-700 dark:text-gray-300">Protocol: ' . e($e['protocol']) . '</p>';
            $cards .= '<button type="button" class="mt-4 w-full rounded-xl border border-gray-300 bg-white px-4 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700">Assign to Patient</button>';
            $cards .= '</div></div>';
        }

        return <<<HTML
        <div class="space-y-6">
            <div class="relative max-w-md">
                <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">{$searchSvg}</div>
                <input type="text" placeholder="Search exercises..." class="w-full rounded-xl border border-gray-300 bg-white py-2 pl-10 pr-4 text-sm shadow-sm dark:border-gray-600 dark:bg-gray-800 dark:text-white" readonly>
            </div>

            <div class="flex flex-wrap gap-2">
                {$tabHtml}
            </div>

            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                {$cards}
            </div>
        </div>
        HTML;
    }
}
