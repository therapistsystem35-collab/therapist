@props(['row', 'mode' => 'activity'])

@php
    // Presentation only: use the existing audit snapshot, without fetching records.
    $action = strtolower($row['action']);
    $category = match (true) {
        preg_match('/failed|blocked|locked|deleted|removed|revoked|cancelled|unlinked/', $action) === 1 => 'danger',
        str_starts_with($action, 'auth.') || str_starts_with($action, 'device.') || str_contains($action, 'password') || str_contains($action, 'lockout') => 'security',
        str_contains($action, 'backup') || str_contains($action, 'export') => 'export',
        str_contains($action, 'reminder') || str_contains($action, 'auto_') || str_contains($action, 'skipped') => 'automation',
        preg_match('/created|uploaded|opened|added/', $action) === 1 => 'create',
        preg_match('/updated|changed|\.set$|assigned|approved|transferred/', $action) === 1 => 'update',
        default => 'neutral',
    };
    $icon = match (true) {
        in_array($category, ['security', 'danger']) && preg_match('/auth|password|device|lockout/', $action) === 1 => 'heroicon-o-shield-check',
        $category === 'danger' => 'heroicon-o-exclamation-circle',
        $category === 'export' => 'heroicon-o-arrow-down-tray',
        $category === 'automation' => 'heroicon-o-bell',
        str_contains($action, 'uploaded') => 'heroicon-o-arrow-up-tray',
        str_starts_with($action, 'appointment.') => 'heroicon-o-calendar-days',
        str_contains($action, 'created') => 'heroicon-o-user-plus',
        $category === 'update' => 'heroicon-o-pencil-square',
        default => 'heroicon-o-clipboard-document-list',
    };
@endphp

@if ($mode === 'entity')
    <div class="system-activity-page__entity">
        @if ($row['entity_url'] !== null)
            <a class="system-activity-page__entity-link" href="{{ $row['entity_url'] }}">
                {{ $row['about'] }}
                {!! \App\Core\Filament\HeroiconSvg::html('heroicon-o-arrow-up-right') !!}
            </a>
        @else
            <span class="system-activity-page__entity-type">{{ $row['about'] }}</span>
        @endif
    </div>
@elseif ($mode === 'badge')
    <span class="system-activity-page__badge system-activity-page__badge--{{ $category }}">
        {!! \App\Core\Filament\HeroiconSvg::html($icon) !!}
        {{ $row['action_label'] }}
    </span>
@else
    <div class="system-activity-page__event">
        <span class="system-activity-page__event-icon system-activity-page__badge--{{ $category }}" aria-hidden="true">
            {!! \App\Core\Filament\HeroiconSvg::html($icon) !!}
        </span>
        <div class="system-activity-page__event-content">
            <span class="system-activity-page__activity">{{ $row['description'] }}</span>
            <span class="system-activity-page__badge system-activity-page__badge--{{ $category }}">{{ $row['action_label'] }}</span>
        </div>
    </div>
@endif
