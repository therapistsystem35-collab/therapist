<?php

namespace App\Filament\Physio\Pages;

use Filament\Panel;
use Filament\Pages\Page;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Schema;

class Dashboard extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-home';

    protected static ?string $navigationLabel = 'Dashboard';

    protected static ?int $navigationSort = -2;

    public static function getRoutePath(Panel $panel): string
    {
        return '/';
    }

    public static function getSlug(?Panel $panel = null): string
    {
        return '';
    }

    public function getTitle(): string
    {
        return 'Dashboard';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Html::make(fn () => $this->getDashboardHtml()),
        ]);
    }

    protected function getDashboardHtml(): string
    {
        $primary = '#3E6AB3';
        $secondary = '#4CAF93';
        return <<<HTML
        <div class="space-y-8">
            <div class="fi-section rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <div class="p-6 sm:p-8">
                    <h2 class="text-2xl font-semibold tracking-tight text-gray-950 dark:text-white">Welcome back, Dr.</h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Ready to help your patients today?</p>
                </div>
            </div>
            <div class="grid gap-4 sm:grid-cols-3">
                <div class="fi-section overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                    <div class="p-5 sm:p-6">
                        <p class="text-sm font-medium text-gray-500 dark:text-gray-400">Today's Appointments</p>
                        <p class="mt-2 text-2xl font-bold tracking-tight text-gray-950 dark:text-white">4</p>
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Scheduled sessions</p>
                    </div>
                </div>
                <div class="fi-section overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                    <div class="p-5 sm:p-6">
                        <p class="text-sm font-medium text-gray-500 dark:text-gray-400">Upcoming Sessions</p>
                        <p class="mt-2 text-2xl font-bold tracking-tight text-gray-950 dark:text-white">4</p>
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">This week</p>
                    </div>
                </div>
                <div class="fi-section overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                    <div class="p-5 sm:p-6">
                        <p class="text-sm font-medium text-gray-500 dark:text-gray-400">Active Patients</p>
                        <p class="mt-2 text-2xl font-bold tracking-tight text-gray-950 dark:text-white">4</p>
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Under your care</p>
                    </div>
                </div>
            </div>
            <div class="fi-section overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <div class="p-6 sm:p-8">
                    <h3 class="text-lg font-semibold text-gray-950 dark:text-white">Quick Actions</h3>
                    <div class="mt-5 flex flex-wrap gap-4">
                        <a href="#" class="inline-flex items-center justify-center rounded-lg px-5 py-2.5 text-sm font-medium text-white shadow-sm fi-btn relative grid-flow-col items-center justify-center font-semibold outline-none transition duration-75 focus-visible:ring-2 fi-btn-color-primary fi-btn-size-md gap-1.5 px-4 py-2" style="background-color: {$primary}">Add Patient</a>
                        <a href="#" class="inline-flex items-center justify-center rounded-lg px-5 py-2.5 text-sm font-medium text-white shadow-sm" style="background-color: {$secondary}">Add Session Note</a>
                        <a href="#" class="inline-flex items-center justify-center rounded-lg px-5 py-2.5 text-sm font-medium text-white shadow-sm fi-btn relative grid-flow-col items-center justify-center font-semibold outline-none transition duration-75 focus-visible:ring-2 fi-btn-color-primary fi-btn-size-md gap-1.5 px-4 py-2" style="background-color: {$primary}">Schedule Appointment</a>
                    </div>
                </div>
            </div>
            <div class="grid gap-6 lg:grid-cols-2">
                <div class="fi-section overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                    <div class="p-6 sm:p-8">
                        <h3 class="text-lg font-semibold text-gray-950 dark:text-white">Today's Schedule – Feb 5, 2026</h3>
                        <ul class="mt-5 space-y-3">
                            <li class="flex items-center gap-4 rounded-lg border border-gray-200 py-3 px-4 dark:border-gray-700">
                                <span class="w-14 text-sm font-medium text-gray-500 dark:text-gray-400">09:00</span>
                                <span class="font-medium text-gray-950 dark:text-white">John Anderson</span>
                            </li>
                            <li class="flex items-center gap-4 rounded-lg border border-gray-200 py-3 px-4 dark:border-gray-700">
                                <span class="w-14 text-sm font-medium text-gray-500 dark:text-gray-400">10:30</span>
                                <span class="font-medium text-gray-950 dark:text-white">Sarah Miller</span>
                            </li>
                        </ul>
                    </div>
                </div>
                <div class="fi-section overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                    <div class="p-6 sm:p-8">
                        <h3 class="text-lg font-semibold text-gray-950 dark:text-white">Recent Patients</h3>
                        <ul class="mt-5 space-y-3">
                            <li class="flex items-center justify-between rounded-lg border border-gray-200 py-3 px-4 dark:border-gray-700">
                                <div class="flex items-center gap-3">
                                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-sm font-semibold text-white" style="background-color: {$primary}">JA</div>
                                    <span class="font-medium text-gray-950 dark:text-white">John Anderson</span>
                                </div>
                                <button type="button" class="text-sm font-medium text-primary-600 hover:text-primary-500 dark:text-primary-400 dark:hover:text-primary-300">View</button>
                            </li>
                            <li class="flex items-center justify-between rounded-lg border border-gray-200 py-3 px-4 dark:border-gray-700">
                                <div class="flex items-center gap-3">
                                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-sm font-semibold text-white" style="background-color: {$primary}">SM</div>
                                    <span class="font-medium text-gray-950 dark:text-white">Sarah Miller</span>
                                </div>
                                <button type="button" class="text-sm font-medium text-primary-600 hover:text-primary-500 dark:text-primary-400 dark:hover:text-primary-300">View</button>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
        HTML;
    }
}
