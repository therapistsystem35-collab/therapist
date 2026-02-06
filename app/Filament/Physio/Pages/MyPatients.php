<?php

namespace App\Filament\Physio\Pages;

use Filament\Pages\Page;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class MyPatients extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static ?string $navigationLabel = 'My Patients';

    protected static ?int $navigationSort = 1;

    public function getTitle(): string
    {
        return 'My Patients';
    }

    public function getSubheading(): ?string
    {
        return 'Manage patients under your care';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->schema([
                    Html::make(fn () => $this->getSearchBarHtml()),
                    Html::make(fn () => $this->getPatientCardsHtml()),
                ]),
        ]);
    }

    protected function getSearchBarHtml(): string
    {
        return <<<'HTML'
        <div class="mb-6">
            <div class="relative max-w-md">
                <input type="text" placeholder="Search patients by name, condition, or email..." class="w-full rounded-lg border border-gray-300 bg-white py-2 pl-10 pr-4 text-sm shadow-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-800 dark:text-white" readonly>
                <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
                    <svg class="h-5 w-5 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                </div>
            </div>
        </div>
        HTML;
    }

    protected function getPatientCardsHtml(): string
    {
        $patients = [
            ['initials' => 'JA', 'name' => 'John Anderson', 'condition' => 'Lower back pain', 'email' => 'john.a@email.com', 'phone' => '+1 555-0123', 'age' => 45, 'gender' => 'Male', 'status' => 'active', 'last_session' => 'Feb 5, 2026', 'next_appt' => 'Feb 12, 2026'],
            ['initials' => 'SM', 'name' => 'Sarah Miller', 'condition' => 'Knee rehabilitation', 'email' => 'sarah.m@email.com', 'phone' => '+1 555-0124', 'age' => 38, 'gender' => 'Female', 'status' => 'active', 'last_session' => 'Feb 4, 2026', 'next_appt' => 'Feb 11, 2026'],
            ['initials' => 'RW', 'name' => 'Robert Wilson', 'condition' => 'Shoulder injury', 'email' => 'robert.w@email.com', 'phone' => '+1 555-0125', 'age' => 52, 'gender' => 'Male', 'status' => 'active', 'last_session' => 'Feb 3, 2026', 'next_appt' => 'Feb 10, 2026'],
            ['initials' => 'LP', 'name' => 'Lisa Park', 'condition' => 'Neck pain', 'email' => 'lisa.p@email.com', 'phone' => '+1 555-0126', 'age' => 34, 'gender' => 'Female', 'status' => 'active', 'last_session' => 'Feb 6, 2026', 'next_appt' => 'Feb 13, 2026'],
        ];

        $cards = '';
        foreach ($patients as $p) {
            $cards .= '<div class="physio-card overflow-hidden">';
            $cards .= '<div class="p-6">';
            $cards .= '<div class="flex items-start gap-4">';
            $cards .= '<div class="physio-avatar">' . e($p['initials']) . '</div>';
            $cards .= '<div class="min-w-0 flex-1">';
            $cards .= '<h3 class="font-semibold text-gray-950 dark:text-white">' . e($p['name']) . '</h3>';
            $cards .= '<p class="mt-0.5 text-sm text-gray-500 dark:text-gray-400">' . e($p['condition']) . '</p>';
            $cards .= '<p class="mt-2 text-xs text-gray-500 dark:text-gray-400">' . e($p['email']) . '</p>';
            $cards .= '<p class="text-xs text-gray-500 dark:text-gray-400">' . e($p['phone']) . '</p>';
            $cards .= '<p class="mt-1 text-xs text-gray-500 dark:text-gray-400">' . e($p['age']) . ' years · ' . e($p['gender']) . '</p>';
            $cards .= '<div class="mt-3 flex flex-wrap items-center gap-2">';
            $cards .= '<span class="physio-badge-active">' . ucfirst($p['status']) . '</span>';
            $cards .= '<span class="text-xs text-gray-500 dark:text-gray-400">Last: ' . e($p['last_session']) . '</span>';
            $cards .= '<span class="text-xs text-gray-500 dark:text-gray-400">Next: ' . e($p['next_appt']) . '</span>';
            $cards .= '</div>';
            $cards .= '<button type="button" class="mt-4 physio-btn-outline">View Profile</button>';
            $cards .= '</div></div></div></div>';
        }

        return '<div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-2">' . $cards . '</div>';
    }
}
