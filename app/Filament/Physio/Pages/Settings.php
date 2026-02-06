<?php

namespace App\Filament\Physio\Pages;

use Filament\Pages\Page;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class Settings extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $navigationLabel = 'Settings';

    protected static ?int $navigationSort = 6;

    public function getTitle(): string
    {
        return 'Settings';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->schema([
                    Html::make(fn () => $this->getSettingsHtml()),
                ]),
        ]);
    }

    protected function getSettingsHtml(): string
    {
        return <<<'HTML'
        <div class="space-y-8">
            <div class="physio-card overflow-hidden">
                <div class="p-6 sm:p-8">
                    <h3 class="text-lg font-semibold text-gray-950 dark:text-white mb-6">Therapist Profile</h3>
                    <div class="grid gap-6 sm:grid-cols-2">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Full Name</label>
                            <input type="text" value="Dr. Michael Chen" class="w-full rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm shadow-sm dark:border-gray-600 dark:bg-gray-800 dark:text-white" readonly>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Email</label>
                            <input type="email" value="michael.chen@clinic.com" class="w-full rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm shadow-sm dark:border-gray-600 dark:bg-gray-800 dark:text-white" readonly>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Phone Number</label>
                            <input type="tel" value="+1 555-0100" class="w-full rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm shadow-sm dark:border-gray-600 dark:bg-gray-800 dark:text-white" readonly>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Specialization</label>
                            <input type="text" value="Physiotherapy" class="w-full rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm shadow-sm dark:border-gray-600 dark:bg-gray-800 dark:text-white" readonly>
                        </div>
                    </div>
                    <div class="mt-6">
                        <button type="button" class="physio-btn-primary">Save Changes</button>
                    </div>
                </div>
            </div>

            <div class="physio-card overflow-hidden">
                <div class="p-6 sm:p-8">
                    <h3 class="text-lg font-semibold text-gray-950 dark:text-white mb-6">Working Hours & Availability</h3>
                    <div class="grid gap-6 sm:grid-cols-2">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Start Time</label>
                            <input type="time" value="09:00" class="w-full rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm shadow-sm dark:border-gray-600 dark:bg-gray-800 dark:text-white" readonly>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">End Time</label>
                            <input type="time" value="17:00" class="w-full rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm shadow-sm dark:border-gray-600 dark:bg-gray-800 dark:text-white" readonly>
                        </div>
                    </div>
                    <div class="mt-6">
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-3">Available Days</label>
                        <div class="flex flex-wrap gap-3">
                            <label class="inline-flex items-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm dark:border-gray-600 dark:bg-gray-800">
                                <input type="checkbox" checked class="rounded border-gray-300 text-primary-600 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-700" disabled>
                                <span class="ml-2 text-gray-700 dark:text-gray-300">Mon</span>
                            </label>
                            <label class="inline-flex items-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm dark:border-gray-600 dark:bg-gray-800">
                                <input type="checkbox" checked class="rounded border-gray-300 text-primary-600 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-700" disabled>
                                <span class="ml-2 text-gray-700 dark:text-gray-300">Tue</span>
                            </label>
                            <label class="inline-flex items-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm dark:border-gray-600 dark:bg-gray-800">
                                <input type="checkbox" checked class="rounded border-gray-300 text-primary-600 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-700" disabled>
                                <span class="ml-2 text-gray-700 dark:text-gray-300">Wed</span>
                            </label>
                            <label class="inline-flex items-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm dark:border-gray-600 dark:bg-gray-800">
                                <input type="checkbox" checked class="rounded border-gray-300 text-primary-600 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-700" disabled>
                                <span class="ml-2 text-gray-700 dark:text-gray-300">Thu</span>
                            </label>
                            <label class="inline-flex items-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm dark:border-gray-600 dark:bg-gray-800">
                                <input type="checkbox" checked class="rounded border-gray-300 text-primary-600 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-700" disabled>
                                <span class="ml-2 text-gray-700 dark:text-gray-300">Fri</span>
                            </label>
                            <label class="inline-flex items-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm dark:border-gray-600 dark:bg-gray-800">
                                <input type="checkbox" class="rounded border-gray-300 text-primary-600 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-700" disabled>
                                <span class="ml-2 text-gray-500 dark:text-gray-400">Sat</span>
                            </label>
                            <label class="inline-flex items-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm dark:border-gray-600 dark:bg-gray-800">
                                <input type="checkbox" class="rounded border-gray-300 text-primary-600 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-700" disabled>
                                <span class="ml-2 text-gray-500 dark:text-gray-400">Sun</span>
                            </label>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        HTML;
    }
}
