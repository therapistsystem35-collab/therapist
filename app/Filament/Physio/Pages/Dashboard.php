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

    public function getHeading(): string
    {
        return '';
    }

    public function getSubheading(): ?string
    {
        return null;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Html::make(fn () => $this->getDashboardHtml()),
        ]);
    }

    protected function getDashboardHtml(): string
    {
        $primary = '#207Fbf';
        $svg = fn ($path, $size = 24) => '<svg class="' . ($size === 20 ? 'h-5 w-5' : 'h-6 w-6') . '" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="' . $path . '"/></svg>';
        $calPath = 'M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5';
        $clockPath = 'M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z';
        $usersPath = 'M18 18.72a9.094 9.094 0 003.741-.479 3 3 0 00-4.682-2.72m.94 3.198l.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0112 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 016 18.719m12 0a5.971 5.971 0 00-.941-3.197m0 0A5.995 5.995 0 0012 12.75a5.995 5.995 0 00-5.058 2.772m0 0a3 3 0 00-4.681 2.72 8.986 8.986 0 003.74.477m.94-3.197a5.971 5.971 0 00-.94 3.197M15 6.75a3 3 0 11-6 0 3 3 0 016 0zm6 3a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0zm-13.5 0a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0z';
        $userPlusPath = 'M19 7.5v3m0 0v3m0-3h3m-3 0h-3m-2.25-4.125a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zM4 19.235v-.11a6.375 6.375 0 0112.75 0v.109A12.318 12.318 0 0110.374 21c-2.331 0-4.512-.645-6.374-1.766z';
        $clipPath = 'M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25z';

        $calIcon = '<span style="color:' . $primary . '">' . $svg($calPath, 24) . '</span>';
        $clockIcon = '<span style="color:' . $primary . '">' . $svg($clockPath, 24) . '</span>';
        $usersIcon = '<span style="color:' . $primary . '">' . $svg($usersPath, 24) . '</span>';
        $userPlusIcon = $svg($userPlusPath, 20);
        $clipIcon = $svg($clipPath, 20);
        $calIconSm = $svg($calPath, 20);

        return <<<HTML
        <div class="space-y-8">
            <div class="physio-card">
                <div class="p-6 sm:p-8">
                    <h2 class="text-2xl font-semibold tracking-tight text-gray-950 dark:text-white">Welcome back, Dr.</h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Ready to help your patients today?</p>
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-3">
                <div class="physio-stat-card flex items-start gap-4">
                    <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-lg" style="background-color: rgba(32, 127, 191, 0.15);">{$calIcon}</div>
                    <div>
                        <p class="text-2xl font-bold tracking-tight text-gray-950 dark:text-white">4</p>
                        <p class="text-sm font-medium text-gray-500 dark:text-gray-400">Today's Appointments</p>
                        <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">Scheduled sessions</p>
                    </div>
                </div>
                <div class="physio-stat-card flex items-start gap-4">
                    <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-lg" style="background-color: rgba(32, 127, 191, 0.15);">{$clockIcon}</div>
                    <div>
                        <p class="text-2xl font-bold tracking-tight text-gray-950 dark:text-white">4</p>
                        <p class="text-sm font-medium text-gray-500 dark:text-gray-400">Upcoming Sessions</p>
                        <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">This week</p>
                    </div>
                </div>
                <div class="physio-stat-card flex items-start gap-4">
                    <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-lg" style="background-color: rgba(32, 127, 191, 0.15);">{$usersIcon}</div>
                    <div>
                        <p class="text-2xl font-bold tracking-tight text-gray-950 dark:text-white">4</p>
                        <p class="text-sm font-medium text-gray-500 dark:text-gray-400">Active Patients</p>
                        <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">Under your care</p>
                    </div>
                </div>
            </div>

            <div class="physio-card">
                <div class="p-6 sm:p-8">
                    <h3 class="text-lg font-semibold text-gray-950 dark:text-white">Quick Actions</h3>
                    <div class="mt-5 flex flex-wrap gap-4">
                        <button type="button" class="physio-btn-primary">{$userPlusIcon} Add Patient</button>
                        <button type="button" class="physio-btn-green">{$clipIcon} Add Session Note</button>
                        <button type="button" class="physio-btn-primary">{$calIconSm} Schedule Appointment</button>
                    </div>
                </div>
            </div>

            <div class="grid gap-6 lg:grid-cols-2">
                <div class="physio-card">
                    <div class="p-6 sm:p-8">
                        <h3 class="text-lg font-semibold text-gray-950 dark:text-white">Today's Schedule – Feb 7, 2026</h3>
                        <ul class="mt-5 space-y-3">
                            <li class="flex items-center gap-4 rounded-lg border border-gray-200 py-3 px-4 dark:border-gray-700">
                                <span class="w-14 shrink-0 text-sm font-medium text-gray-500 dark:text-gray-400">09:00</span>
                                <div class="min-w-0 flex-1">
                                    <span class="font-medium text-gray-950 dark:text-white">John Anderson</span>
                                    <p class="text-sm text-gray-500 dark:text-gray-400">Lower back pain</p>
                                </div>
                                <span class="physio-badge-scheduled shrink-0">Scheduled</span>
                            </li>
                            <li class="flex items-center gap-4 rounded-lg border border-gray-200 py-3 px-4 dark:border-gray-700">
                                <span class="w-14 shrink-0 text-sm font-medium text-gray-500 dark:text-gray-400">10:30</span>
                                <div class="min-w-0 flex-1">
                                    <span class="font-medium text-gray-950 dark:text-white">Sarah Miller</span>
                                    <p class="text-sm text-gray-500 dark:text-gray-400">Knee rehabilitation</p>
                                </div>
                                <span class="physio-badge-scheduled shrink-0">Scheduled</span>
                            </li>
                            <li class="flex items-center gap-4 rounded-lg border border-gray-200 py-3 px-4 dark:border-gray-700">
                                <span class="w-14 shrink-0 text-sm font-medium text-gray-500 dark:text-gray-400">14:00</span>
                                <div class="min-w-0 flex-1">
                                    <span class="font-medium text-gray-950 dark:text-white">Robert Wilson</span>
                                    <p class="text-sm text-gray-500 dark:text-gray-400">Shoulder injury</p>
                                </div>
                                <span class="physio-badge-scheduled shrink-0">Scheduled</span>
                            </li>
                        </ul>
                    </div>
                </div>
                <div class="physio-card">
                    <div class="p-6 sm:p-8">
                        <h3 class="text-lg font-semibold text-gray-950 dark:text-white">Recent Patients</h3>
                        <ul class="mt-5 space-y-3">
                            <li class="flex items-center justify-between rounded-lg border border-gray-200 py-3 px-4 dark:border-gray-700">
                                <div class="flex items-center gap-3">
                                    <div class="physio-avatar">JA</div>
                                    <span class="font-medium text-gray-950 dark:text-white">John Anderson</span>
                                </div>
                                <button type="button" class="physio-btn-outline">View Profile</button>
                            </li>
                            <li class="flex items-center justify-between rounded-lg border border-gray-200 py-3 px-4 dark:border-gray-700">
                                <div class="flex items-center gap-3">
                                    <div class="physio-avatar">SM</div>
                                    <span class="font-medium text-gray-950 dark:text-white">Sarah Miller</span>
                                </div>
                                <button type="button" class="physio-btn-outline">View Profile</button>
                            </li>
                            <li class="flex items-center justify-between rounded-lg border border-gray-200 py-3 px-4 dark:border-gray-700">
                                <div class="flex items-center gap-3">
                                    <div class="physio-avatar">RW</div>
                                    <span class="font-medium text-gray-950 dark:text-white">Robert Wilson</span>
                                </div>
                                <button type="button" class="physio-btn-outline">View Profile</button>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
        HTML;
    }
}
