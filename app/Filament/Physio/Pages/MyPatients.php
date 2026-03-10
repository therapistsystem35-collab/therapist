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
                    Html::make(fn () => $this->getMyPatientsHtml()),
                ]),
        ]);
    }

    protected function getMyPatientsHtml(): string
    {
        $patients = [
            ['initials' => 'JA', 'name' => 'John Anderson', 'condition' => 'Lower back pain', 'email' => 'john.a@email.com', 'phone' => '+1 555-1001', 'age' => '35', 'gender' => 'male', 'status' => 'active', 'last_session' => 'Feb 3', 'next_appt' => 'Feb 7'],
            ['initials' => 'SM', 'name' => 'Sarah Miller', 'condition' => 'Knee rehabilitation', 'email' => 'sarah.m@email.com', 'phone' => '+1 555-1002', 'age' => '42', 'gender' => 'female', 'status' => 'active', 'last_session' => 'Feb 4', 'next_appt' => 'Feb 8'],
            ['initials' => 'RW', 'name' => 'Robert Wilson', 'condition' => 'Shoulder injury', 'email' => 'robert.w@email.com', 'phone' => '+1 555-1003', 'age' => '52', 'gender' => 'male', 'status' => 'active', 'last_session' => 'Feb 2', 'next_appt' => 'Feb 6'],
        ];

        $searchSvg = '<svg style="width:18px;height:18px" class="shrink-0 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>';
        $emailSvg = '<svg style="width:14px;height:14px" class="shrink-0 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>';
        $phoneSvg = '<svg style="width:14px;height:14px" class="shrink-0 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>';
        $calSvg = '<svg style="width:14px;height:14px" class="shrink-0 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>';
        $plusSvg = '<svg style="width:16px;height:16px" class="shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>';

        $cards = '';
        foreach ($patients as $p) {
            $cards .= '<div class="physio-card overflow-hidden">';
            $cards .= '<div class="p-6 flex flex-col">';
            $cards .= '<div class="flex items-start justify-between mb-3">';
            $cards .= '<div class="physio-avatar physio-avatar-lg">' . e($p['initials']) . '</div>';
            $cards .= '<span class="physio-badge-active">' . ucfirst($p['status']) . '</span>';
            $cards .= '</div>';
            $cards .= '<h3 class="font-semibold text-gray-950 dark:text-white">' . e($p['name']) . '</h3>';
            $cards .= '<p class="text-sm text-gray-600 dark:text-gray-400 mt-0.5">' . e($p['condition']) . '</p>';
            $cards .= '<div class="mt-4 space-y-1.5 text-sm text-gray-600 dark:text-gray-400">';
            $cards .= '<div class="flex items-center gap-2"><span>' . $emailSvg . '</span>' . e($p['email']) . '</div>';
            $cards .= '<div class="flex items-center gap-2"><span>' . $phoneSvg . '</span>' . e($p['phone']) . '</div>';
            $cards .= '<div class="flex items-center gap-2"><span>' . $calSvg . '</span>' . e($p['age']) . ' yrs, ' . e($p['gender']) . '</div>';
            $cards .= '</div>';
            $cards .= '<div class="mt-4 pt-4 border-t border-gray-200 dark:border-gray-700 text-xs text-gray-500 dark:text-gray-400 space-y-1">';
            $cards .= '<p>Last session: ' . e($p['last_session']) . '</p>';
            $cards .= '<p>Next appointment: ' . e($p['next_appt']) . '</p>';
            $cards .= '</div>';
            $cards .= '<button type="button" class="physio-btn-primary w-full justify-center mt-4">View Profile</button>';
            $cards .= '</div></div>';
        }

        return <<<HTML
        <div class="space-y-6">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="relative flex-1 max-w-md">
                    <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">{$searchSvg}</div>
                    <input type="text" placeholder="Search patients by name, email, or condition..." class="w-full rounded-xl border border-gray-300 bg-white py-2 pl-10 pr-4 text-sm shadow-sm dark:border-gray-600 dark:bg-gray-800 dark:text-white" readonly>
                </div>
                <button type="button" class="physio-btn-primary">{$plusSvg} Add Patient</button>
            </div>

            <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                {$cards}
            </div>
        </div>
        HTML;
    }
}
