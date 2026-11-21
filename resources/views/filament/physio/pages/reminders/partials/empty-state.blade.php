{{--
    The page's empty states, one copy each. While a limited Past range is in force ($rangeLabel),
    every Past empty state also offers to show all dates: the rows may only be older.
    @var string $state  upcoming | past | range | search | filter
    @var string|null $rangeLabel  "Last 7 days" / "Last 30 days", or null (All, or Upcoming)
--}}
@php $rangeLabel ??= null; @endphp
@switch($state)
    @case('search')
        <x-ui.empty-state
            data-empty="search"
            title="No patients match your search"
            icon="magnifying-glass"
        >
            <x-slot:actions>
                <button type="button" class="rm-link" wire:click="clearSearch">Clear search</button>
                @if ($rangeLabel !== null)
                    <button type="button" class="rm-link" wire:click="setRange('all')" data-action="show-all-dates">Search all dates</button>
                @endif
            </x-slot:actions>
        </x-ui.empty-state>
        @break

    @case('filter')
        <x-ui.empty-state
            data-empty="filter"
            title="No reminders with this status"
            description="Choose another status above, or show every reminder."
            icon="funnel"
        >
            <x-slot:actions>
                <button type="button" class="rm-link" wire:click="setStatus('')">Show all</button>
                @if ($rangeLabel !== null)
                    <button type="button" class="rm-link" wire:click="setRange('all')" data-action="show-all-dates">Show all dates</button>
                @endif
            </x-slot:actions>
        </x-ui.empty-state>
        @break

    @case('range')
        <x-ui.empty-state
            data-empty="range"
            :title="'No reminders in the '.\Illuminate\Support\Str::lower($rangeLabel ?? 'Last 7 days')"
            description="Older reminders are still here. Show every date to see them."
            icon="calendar-days"
        >
            <x-slot:actions>
                <button type="button" class="rm-link" wire:click="setRange('all')" data-action="show-all-dates">Show all</button>
            </x-slot:actions>
        </x-ui.empty-state>
        @break

    @case('past')
        <x-ui.empty-state
            data-empty="past"
            title="No past reminders yet"
            description="Reminders for appointments that already happened will show up here."
            icon="chat-bubble-left-right"
        />
        @break

    @default
        <x-ui.empty-state
            data-empty="upcoming"
            title="No upcoming reminders"
            description="Reminders for your upcoming appointments will show up here."
            icon="calendar-days"
        />
@endswitch
