@php
    use App\Filament\Physio\Pages\Reminders;
@endphp

<x-filament::page>
    @push('styles')
        <link href="{{ asset('css/filament/Physio/Pages/reminders.css') }}?v={{ @filemtime(public_path('css/filament/Physio/Pages/reminders.css')) }}" rel="stylesheet">
    @endpush

    @if ($locked)
        <div class="rm-page rm-page--locked">
            <header class="rm-page__header">
                <div class="rm-page__heading">
                    <h1 class="rm-page__title">WhatsApp reminders</h1>
                    <p class="rm-page__subtitle">WhatsApp reminders TheraLink sends your patients before each appointment.</p>
                </div>
            </header>

            @include('filament.physio.partials.feature-lock-screen', $lock)
        </div>
    @else
        <div
            class="rm-page"
            x-data="{
                scrollListTop() {
                    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                    this.$refs.listTop?.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'start' });
                },
            }"
            x-on:reminders-scroll-top.window="scrollListTop()"
        >
            <header class="rm-page__header">
                <div class="rm-page__heading">
                    <h1 class="rm-page__title">WhatsApp reminders</h1>
                    <p class="rm-page__subtitle">Track whether each appointment reminder reached your patient.</p>
                </div>
            </header>

            @if ($paused)
                <div class="rm-notice" role="status" data-notice="paused">
                    <x-ui.icon name="information-circle" class="rm-notice__icon" />
                    <div>
                        <p class="rm-notice__title">Reminders are paused by TheraLink</p>
                        <p class="rm-notice__body">TheraLink has paused WhatsApp reminders for now, so new reminders are not going out. Reminders already sent are still listed here.</p>
                    </div>
                </div>
            @endif

            <nav class="rm-tabs" role="tablist" aria-label="Reminder views" x-ref="listTop">
                <button
                    type="button"
                    role="tab"
                    @class(['rm-tabs__tab', 'rm-tabs__tab--active' => $tab === Reminders::TAB_PAST])
                    aria-selected="{{ $tab === Reminders::TAB_PAST ? 'true' : 'false' }}"
                    wire:click="setTab('{{ Reminders::TAB_PAST }}')"
                >Past</button>
                <button
                    type="button"
                    role="tab"
                    @class(['rm-tabs__tab', 'rm-tabs__tab--active' => $tab === Reminders::TAB_UPCOMING])
                    aria-selected="{{ $tab === Reminders::TAB_UPCOMING ? 'true' : 'false' }}"
                    wire:click="setTab('{{ Reminders::TAB_UPCOMING }}')"
                >Upcoming</button>
            </nav>

            @include('filament.physio.pages.reminders.partials.list')
        </div>
    @endif
</x-filament::page>
