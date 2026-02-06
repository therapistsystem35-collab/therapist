<?php

namespace App\Filament\Physio\Pages;

use Filament\Pages\Page;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class Notifications extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-bell';

    protected static ?string $navigationLabel = 'Notifications';

    protected static ?int $navigationSort = 5;

    public function getTitle(): string
    {
        return 'Notifications';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->schema([
                    Html::make(fn () => $this->getNotificationsHtml()),
                ]),
        ]);
    }

    protected function getNotificationsHtml(): string
    {
        $notifications = [
            ['icon' => 'calendar', 'title' => 'Appointment Reminder', 'description' => 'John Anderson has an appointment tomorrow at 09:00', 'timestamp' => '2 hours ago', 'unread' => true],
            ['icon' => 'clipboard', 'title' => 'Session Note Due', 'description' => 'Session note for Sarah Miller (Feb 4) is pending', 'timestamp' => '5 hours ago', 'unread' => true],
            ['icon' => 'user', 'title' => 'New Patient Assignment', 'description' => 'Lisa Park has been assigned to your care', 'timestamp' => 'Yesterday', 'unread' => false],
            ['icon' => 'bell', 'title' => 'Schedule Change', 'description' => 'Robert Wilson rescheduled his appointment to Feb 10', 'timestamp' => '2 days ago', 'unread' => false],
        ];

        $bellSvg = '<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>';
        $calSvg = '<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>';
        $clipSvg = '<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>';
        $userSvg = '<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>';

        $iconMap = ['calendar' => $calSvg, 'clipboard' => $clipSvg, 'user' => $userSvg, 'bell' => $bellSvg];

        $header = <<<'HTML'
        <div class="mb-6 flex justify-end">
            <button type="button" class="physio-btn-outline">Mark all as read</button>
        </div>
        HTML;

        $items = '';
        foreach ($notifications as $n) {
            $dot = $n['unread'] ? '<span class="absolute left-0 top-1/2 -translate-y-1/2 h-2 w-2 rounded-full bg-primary-500" style="background-color:#207Fbf"></span>' : '';
            $icon = $iconMap[$n['icon']] ?? $bellSvg;
            $items .= '<div class="physio-card p-4 flex items-start gap-4 relative pl-6">';
            $items .= $dot;
            $items .= '<div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg text-gray-500" style="background-color:rgba(32,127,191,0.1)">' . $icon . '</div>';
            $items .= '<div class="min-w-0 flex-1">';
            $items .= '<h3 class="font-semibold text-gray-950 dark:text-white">' . e($n['title']) . '</h3>';
            $items .= '<p class="mt-0.5 text-sm text-gray-500 dark:text-gray-400">' . e($n['description']) . '</p>';
            $items .= '<p class="mt-1 text-xs text-gray-400 dark:text-gray-500">' . e($n['timestamp']) . '</p>';
            $items .= '</div>';
            if ($n['unread']) {
                $items .= '<button type="button" class="physio-btn-outline shrink-0 text-xs">Mark as read</button>';
            }
            $items .= '</div>';
        }

        return $header . '<div class="space-y-3">' . $items . '</div>';
    }
}
