@props([
    'name',
])

@php
    $component = match ($name) {
        'calendar-event' => 'heroicon-o-calendar-days',
        'calendar-plus' => 'heroicon-o-calendar',
        'plus' => 'heroicon-o-plus',
        'dots-vertical' => 'heroicon-o-ellipsis-vertical',
        'download' => 'heroicon-o-arrow-down-tray',
        'send' => 'heroicon-o-paper-airplane',
        'unlink' => 'heroicon-o-link-slash',
        'folder' => 'heroicon-o-folder',
        'folder-open' => 'heroicon-o-folder-open',
        'heart-monitor' => 'heroicon-o-heart',
        'scissors' => 'heroicon-o-scissors',
        'activity' => 'heroicon-o-bolt',
        'files' => 'heroicon-o-document-duplicate',
        'file-text' => 'heroicon-o-document-text',
        'pencil' => 'heroicon-o-pencil',
        'info-circle' => 'heroicon-o-information-circle',
        'lock' => 'heroicon-o-lock-closed',
        'phone-off' => 'heroicon-o-phone-x-mark',
        'shield-off' => 'heroicon-o-shield-exclamation',
        'check' => 'heroicon-o-check',
        'eye' => 'heroicon-o-eye',
        default => 'heroicon-o-question-mark-circle',
    };
@endphp

<x-dynamic-component :component="$component" {{ $attributes }} />
