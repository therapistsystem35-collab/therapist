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

    public function getSubheading(): ?string
    {
        return 'Stay updated with important alerts and reminders';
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
            ['icon' => 'calendar', 'title' => 'Upcoming Appointment', 'description' => 'Session with John Anderson scheduled for today at 9:00 AM', 'timestamp' => '2 hours ago', 'unread' => true, 'color' => 'rgba(32, 127, 191, 0.15)'],
            ['icon' => 'clock', 'title' => 'Follow-up Required', 'description' => 'Sarah Mitchell needs to schedule her next appointment', 'timestamp' => '5 hours ago', 'unread' => true, 'color' => 'rgba(76, 175, 147, 0.2)'],
            ['icon' => 'bell', 'title' => 'Session Note Reminder', 'description' => "Don't forget to complete session notes for yesterday's appointments", 'timestamp' => '1 day ago', 'unread' => true, 'color' => 'rgba(249, 115, 22, 0.2)'],
            ['icon' => 'calendar', 'title' => 'Appointment Confirmed', 'description' => 'David Lee confirmed his appointment for Feb 6 at 2:00 PM', 'timestamp' => '1 day ago', 'unread' => false, 'color' => 'rgba(32, 127, 191, 0.15)'],
        ];

        $bellSvg = '<svg style="width:18px;height:18px" class="shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>';
        $calSvg = '<svg style="width:18px;height:18px" class="shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>';
        $clockSvg = '<svg style="width:18px;height:18px" class="shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>';

        $iconMap = ['calendar' => $calSvg, 'clock' => $clockSvg, 'bell' => $bellSvg];

        $dotColors = ['calendar' => '#207Fbf', 'clock' => '#4CAF93', 'bell' => '#f97316'];

        $html = '<div class="space-y-6">';
        $html .= '<div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">';
        $html .= '<div class="flex items-center gap-3">';
        $html .= '<h2 class="text-lg font-semibold text-gray-950 dark:text-white">Notifications</h2>';
        $html .= '<span class="rounded-full bg-green-500 px-2.5 py-0.5 text-xs font-medium text-white">3 new</span>';
        $html .= '</div>';
        $html .= '<button type="button" class="physio-btn-outline">Mark All as Read</button>';
        $html .= '</div>';

        $html .= '<div class="space-y-3">';
        foreach ($notifications as $n) {
            $icon = $iconMap[$n['icon']] ?? $bellSvg;
            $dotColor = $dotColors[$n['icon']] ?? '#207Fbf';
            $html .= '<div class="physio-card p-4 flex items-start gap-4 relative">';
            if ($n['unread']) {
                $html .= '<span class="absolute right-4 top-4 h-2 w-2 rounded-full shrink-0" style="background-color:' . $dotColor . '"></span>';
            }
            $html .= '<div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg" style="background-color:' . $n['color'] . '">' . $icon . '</div>';
            $html .= '<div class="min-w-0 flex-1 pr-6">';
            $html .= '<h3 class="font-semibold text-gray-950 dark:text-white">' . e($n['title']) . '</h3>';
            $html .= '<p class="mt-0.5 text-sm text-gray-500 dark:text-gray-400">' . e($n['description']) . '</p>';
            $html .= '<p class="mt-1 text-xs text-gray-400 dark:text-gray-500">' . e($n['timestamp']) . '</p>';
            $html .= '</div>';
            if ($n['unread']) {
                $html .= '<button type="button" class="physio-btn-outline shrink-0 text-xs">Mark as read</button>';
            }
            $html .= '</div>';
        }
        $html .= '</div></div>';

        return $html;
    }
}
