<?php

namespace App\Filament\Physio\Pages;

use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;

class Settings extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $navigationLabel = 'Settings';

    protected static ?int $navigationSort = 6;

    public function getTitle(): string
    {
        return 'Settings';
    }

    public function getSubheading(): ?string
    {
        return 'Manage your account, clinic information, and preferences.';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            // SECTION 1 — PAGE HEADER
            Section::make()
                ->schema([
                    Text::make('Settings')
                        ->size(TextSize::Large)
                        ->weight(FontWeight::Bold),
                    Text::make('Manage your account, clinic information, and preferences.')
                        ->size(TextSize::Small)
                        ->color('gray'),
                ]),

            // SECTION 2 — PROFILE SETTINGS
            Section::make('Profile')
                ->contained()
                ->description('Your personal information.')
                ->schema([
                    Html::make(fn () => $this->renderProfileCard()),
                ]),

            // SECTION 3 — CLINIC INFORMATION
            Section::make('Clinic Information')
                ->contained()
                ->description('Your clinic details.')
                ->schema([
                    Html::make(fn () => $this->renderClinicCard()),
                ]),

            // SECTION 4 — WORKING HOURS
            Section::make('Working Hours')
                ->contained()
                ->description('Your weekly schedule.')
                ->schema([
                    Html::make(fn () => $this->renderWorkingHoursCard()),
                ]),

            // SECTION 5 — NOTIFICATION PREFERENCES
            Section::make('Notifications')
                ->contained()
                ->description('Choose what to be notified about.')
                ->schema([
                    Html::make(fn () => $this->renderNotificationCard()),
                ]),

            // SECTION 6 — SECURITY
            Section::make('Security')
                ->contained()
                ->description('Password and account security.')
                ->schema([
                    Html::make(fn () => $this->renderSecurityCard()),
                ]),

            // SECTION 7 — PREFERENCES
            Section::make('Preferences')
                ->contained()
                ->description('Language, time zone, and theme.')
                ->schema([
                    Html::make(fn () => $this->renderPreferencesCard()),
                ]),
        ]);
    }

    protected function fieldHtml(string $label, string $value, string $type = 'text'): string
    {
        $inputClass = 'fi-input block w-full rounded-lg border-gray-300 shadow-sm text-sm dark:border-gray-600 dark:bg-gray-800 dark:text-white px-3 py-2 mt-1';
        return '<div class="space-y-1"><label class="block text-sm font-medium text-gray-700 dark:text-gray-300">' . e($label) . '</label>'
            . '<input type="' . e($type) . '" value="' . e($value) . '" class="' . $inputClass . '" readonly></div>';
    }

    protected function renderProfileCard(): string
    {
        $inputClass = 'fi-input block w-full rounded-lg border-gray-300 shadow-sm text-sm dark:border-gray-600 dark:bg-gray-800 dark:text-white px-3 py-2 mt-1';
        $html = '<div class="flex flex-col sm:flex-row gap-6">';
        $html .= '<div class="flex flex-col items-center gap-2 sm:items-start">';
        $html .= '<div class="h-24 w-24 rounded-full bg-gray-200 dark:bg-gray-700 flex items-center justify-center text-gray-500 dark:text-gray-400 text-sm">Profile picture</div>';
        $html .= '<span class="text-xs text-gray-500 dark:text-gray-400">Placeholder</span>';
        $html .= '</div>';
        $html .= '<div class="flex-1 grid gap-4 sm:grid-cols-2">';
        $html .= $this->fieldHtml('Full Name', 'Dr. Alex Garcia');
        $html .= $this->fieldHtml('Email', 'alex@theralink.com', 'email');
        $html .= $this->fieldHtml('Phone Number', '+961 70 123 456', 'tel');
        $html .= '</div></div>';
        $html .= '<div class="mt-4 pt-4 border-t border-gray-200 dark:border-gray-700">';
        $html .= '<button type="button" class="fi-btn fi-btn-color-primary fi-btn-size-sm px-3 py-2 text-sm rounded-lg font-medium">Update Profile</button>';
        $html .= '</div>';
        return $html;
    }

    protected function renderClinicCard(): string
    {
        $html = '<div class="grid gap-4 sm:grid-cols-2">';
        $html .= $this->fieldHtml('Clinic Name', 'Garcia Physiotherapy');
        $html .= $this->fieldHtml('Specialty', 'Sports Rehabilitation');
        $html .= $this->fieldHtml('Clinic Address', 'Beirut, Lebanon');
        $html .= $this->fieldHtml('Clinic Phone', '+961 1 234 567', 'tel');
        $html .= '</div>';
        return $html;
    }

    protected function renderWorkingHoursCard(): string
    {
        $rows = [
            'Monday' => '09:00 – 17:00',
            'Tuesday' => '09:00 – 17:00',
            'Wednesday' => '09:00 – 17:00',
            'Thursday' => '09:00 – 17:00',
            'Friday' => '09:00 – 15:00',
            'Saturday' => 'Closed',
            'Sunday' => 'Closed',
        ];
        $inputClass = 'fi-input block w-full rounded-lg border-gray-300 shadow-sm text-sm dark:border-gray-600 dark:bg-gray-800 dark:text-white px-3 py-2';
        $html = '<div class="space-y-3">';
        foreach ($rows as $day => $hours) {
            $html .= '<div class="flex flex-col sm:flex-row sm:items-center gap-2 sm:gap-4">';
            $html .= '<label class="w-28 text-sm font-medium text-gray-700 dark:text-gray-300 shrink-0">' . e($day) . '</label>';
            $html .= '<input type="text" value="' . e($hours) . '" class="' . $inputClass . ' sm:max-w-xs" readonly>';
            $html .= '</div>';
        }
        $html .= '</div>';
        return $html;
    }

    protected function renderNotificationCard(): string
    {
        $options = [
            'Email notifications' => true,
            'Appointment reminders' => true,
            'Patient activity alerts' => true,
            'System updates' => false,
        ];
        $html = '<div class="space-y-4">';
        foreach ($options as $label => $on) {
            $toggleClass = $on ? 'bg-primary-600' : 'bg-gray-200 dark:bg-gray-600';
            $knobClass = $on ? 'translate-x-5' : 'translate-x-0.5';
            $html .= '<div class="flex items-center justify-between py-2">';
            $html .= '<span class="text-sm font-medium text-gray-700 dark:text-gray-300">' . e($label) . '</span>';
            $html .= '<button type="button" class="relative inline-flex h-6 w-11 shrink-0 cursor-pointer rounded-full border border-transparent transition-colors ' . $toggleClass . '" aria-label="Toggle">';
            $html .= '<span class="pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow ring-0 transition ' . $knobClass . '"></span>';
            $html .= '</button>';
            $html .= '</div>';
        }
        $html .= '</div>';
        return $html;
    }

    protected function renderSecurityCard(): string
    {
        $inputClass = 'fi-input block w-full rounded-lg border-gray-300 shadow-sm text-sm dark:border-gray-600 dark:bg-gray-800 dark:text-white px-3 py-2 mt-1';
        $html = '<div class="space-y-4 max-w-md">';
        $html .= '<div><label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Current Password</label><input type="password" placeholder="••••••••" class="' . $inputClass . '" readonly></div>';
        $html .= '<div><label class="block text-sm font-medium text-gray-700 dark:text-gray-300">New Password</label><input type="password" placeholder="••••••••" class="' . $inputClass . '" readonly></div>';
        $html .= '<div><label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Confirm Password</label><input type="password" placeholder="••••••••" class="' . $inputClass . '" readonly></div>';
        $html .= '<div class="flex flex-wrap gap-2 pt-2">';
        $html .= '<button type="button" class="fi-btn fi-btn-color-primary fi-btn-size-sm px-3 py-2 text-sm rounded-lg font-medium">Update Password</button>';
        $html .= '<button type="button" class="fi-btn fi-btn-outline fi-btn-color-gray fi-btn-size-sm px-3 py-2 text-sm rounded-lg font-medium">Enable Two-Factor Authentication</button>';
        $html .= '</div></div>';
        return $html;
    }

    protected function renderPreferencesCard(): string
    {
        $selectClass = 'fi-select block w-full rounded-lg border-gray-300 shadow-sm text-sm dark:border-gray-600 dark:bg-gray-800 dark:text-white py-2 px-3 mt-1 max-w-xs';
        $html = '<div class="space-y-4">';
        $html .= '<div><label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Language</label><select class="' . $selectClass . '" readonly><option>English</option></select></div>';
        $html .= '<div><label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Time Zone</label><select class="' . $selectClass . '" readonly><option>Asia/Beirut (UTC+3)</option></select></div>';
        $html .= '<div><label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Theme</label><select class="' . $selectClass . '" readonly><option>Light</option><option>Dark</option><option>System</option></select></div>';
        $html .= '</div>';
        return $html;
    }
}
