{{-- Lead summary cards. Each card is a button that applies the filter it counts. --}}
@php
    $leadCards = [
        ['key' => 'total', 'label' => 'Total leads', 'value' => $stats->total, 'note' => 'Show all leads', 'tone' => null],
        ['key' => 'new_this_week', 'label' => 'New this week', 'value' => $stats->newThisWeek, 'note' => 'Added in the last '.max(1, (int) config('therapist_leads.new_this_week_days', 7)).' days', 'tone' => 'teal'],
        ['key' => 'contacted', 'label' => 'Contacted', 'value' => $stats->contacted, 'note' => 'Status Contacted', 'tone' => null],
        ['key' => 'interested', 'label' => 'Interested', 'value' => $stats->interested, 'note' => 'Status Interested', 'tone' => 'teal'],
        ['key' => 'subscribed', 'label' => 'Subscribed', 'value' => $stats->subscribed, 'note' => 'Status Subscribed', 'tone' => 'green'],
        ['key' => 'overdue', 'label' => 'Overdue follow-ups', 'value' => $stats->overdue, 'note' => 'Follow-up date has passed', 'tone' => 'amber'],
    ];
@endphp
<section class="leads-page__summary-cards" aria-label="Lead summary">
    <div class="leads-page__cards">
        @foreach ($leadCards as $card)
            @php($isActiveCard = $activeCard === $card['key'])
            <button
                type="button"
                @class([
                    'leads-page__card',
                    'leads-page__card--'.$card['tone'] => $card['tone'] !== null,
                    'leads-page__card--active' => $isActiveCard,
                ])
                wire:click="filterByCard('{{ $card['key'] }}')"
                aria-pressed="{{ $isActiveCard ? 'true' : 'false' }}"
                aria-label="{{ $card['label'] }}: {{ number_format($card['value']) }}. Show these leads."
                data-card="{{ $card['key'] }}"
            >
                <span class="leads-page__card-label">{{ $card['label'] }}</span>
                <strong class="leads-page__card-value">{{ number_format($card['value']) }}</strong>
                <span class="leads-page__card-note">{{ $card['note'] }}</span>
            </button>
        @endforeach
    </div>
</section>
