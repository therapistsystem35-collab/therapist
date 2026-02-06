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
        $iconSvg = '<svg class="h-10 w-10 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"/></svg>';

        $exercises = [
            ['name' => 'Bird Dog', 'description' => 'Quadruped exercise targeting core stability and spinal extension.', 'protocol' => '3 sets × 10 reps', 'category' => 'Strength'],
            ['name' => 'Dead Bug', 'description' => 'Supine exercise for core control and anti-extension.', 'protocol' => '3 sets × 12 reps', 'category' => 'Strength'],
            ['name' => 'Cat-Cow Stretch', 'description' => 'Gentle spinal mobility exercise for flexion and extension.', 'protocol' => '2 sets × 8 reps', 'category' => 'Flexibility'],
            ['name' => 'Clamshell', 'description' => 'Side-lying hip external rotation for gluteus medius activation.', 'protocol' => '3 sets × 15 reps', 'category' => 'Strength'],
            ['name' => 'Single-Leg Balance', 'description' => 'Proprioceptive and balance training.', 'protocol' => '30 sec × 3 each leg', 'category' => 'Balance'],
            ['name' => 'Wall Sit', 'description' => 'Isometric quadriceps and glute strengthening.', 'protocol' => '3 sets × 30 sec', 'category' => 'Strength'],
            ['name' => 'Hip Flexor Stretch', 'description' => 'Stretch for iliopsoas and quadriceps.', 'protocol' => '30 sec × 2 each', 'category' => 'Flexibility'],
            ['name' => 'Stationary Bike', 'description' => 'Low-impact cardiovascular conditioning.', 'protocol' => '15-20 min', 'category' => 'Cardio'],
        ];

        $tabs = ['All', 'Mobility', 'Strength', 'Balance', 'Flexibility', 'Cardio'];

        $tabHtml = '';
        foreach ($tabs as $i => $tab) {
            $active = $i === 0 ? 'bg-white shadow dark:bg-gray-700 dark:text-white' : 'text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-300';
            $tabHtml .= '<button type="button" class="rounded-lg px-4 py-2 text-sm font-medium ' . $active . '">' . e($tab) . '</button>';
        }

        $cards = '';
        foreach ($exercises as $e) {
            $catClass = match (strtolower($e['category'])) {
                'strength' => 'physio-badge-scheduled',
                'flexibility' => 'physio-badge-active',
                'balance' => 'physio-badge-scheduled',
                'cardio' => 'physio-badge-missed',
                default => 'physio-badge-scheduled',
            };
            $cards .= '<div class="physio-card overflow-hidden">';
            $cards .= '<div class="p-6">';
            $cards .= '<div class="flex items-start gap-4">';
            $cards .= '<div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-lg bg-gray-100 dark:bg-gray-700">' . $iconSvg . '</div>';
            $cards .= '<div class="min-w-0 flex-1">';
            $cards .= '<h3 class="font-semibold text-gray-950 dark:text-white">' . e($e['name']) . '</h3>';
            $cards .= '<p class="mt-1 text-sm text-gray-500 dark:text-gray-400">' . e($e['description']) . '</p>';
            $cards .= '<p class="mt-2 text-xs font-medium text-gray-600 dark:text-gray-300">Protocol: ' . e($e['protocol']) . '</p>';
            $cards .= '<span class="mt-2 inline-block ' . $catClass . '">' . e($e['category']) . '</span>';
            $cards .= '</div>';
            $cards .= '<button type="button" class="physio-btn-primary shrink-0">Assign to Patient</button>';
            $cards .= '</div></div></div>';
        }

        return <<<HTML
        <div class="mb-6">
            <div class="relative max-w-md">
                <input type="text" placeholder="Search exercises..." class="w-full rounded-lg border border-gray-300 bg-white py-2 pl-10 pr-4 text-sm shadow-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-800 dark:text-white" readonly>
                <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
                    <svg class="h-5 w-5 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                </div>
            </div>
        </div>
        <div class="mb-6 flex flex-wrap gap-2 border-b border-gray-200 dark:border-gray-700 pb-4">
            {$tabHtml}
        </div>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-2">
            {$cards}
        </div>
        HTML;
    }
}
