@props(['options'])

@php
    $actorItems = collect(['all' => 'All actors', 'system' => 'System', 'patient' => 'Patient'] + $options)
        ->map(fn ($label, $value) => ['value' => (string) $value, 'label' => $label])->values()->all();
@endphp

<div
    class="system-activity-page__combobox system-activity-page__actor-filter"
    x-data="{
        open: false, query: '', active: 0,
        items: @js($actorItems),
        get matches() { return this.items.filter(item => item.label.toLocaleLowerCase().includes(this.query.trim().toLocaleLowerCase())); },
        get label() { return this.items.find(item => item.value === String($wire.actorId))?.label || 'All actors'; },
        show() { this.open = true; this.query = ''; this.active = 0; this.$nextTick(() => this.$refs.search.focus()); },
        close() { this.open = false; this.$refs.trigger.focus(); },
        move(step) {
            if (!this.matches.length) return;
            this.active = (this.active + step + this.matches.length) % this.matches.length;
            this.$nextTick(() => document.getElementById('sa-actor-option-' + this.active)?.scrollIntoView({ block: 'nearest' }));
        },
        choose(item) { if (!item) return; $wire.selectActorId(item.value); this.close(); },
    }"
    x-on:click.outside="open = false"
    x-on:keydown.escape.stop.prevent="close()"
    x-on:focusout="if (!$el.contains($event.relatedTarget)) open = false"
>
    <button type="button" class="system-activity-page__filter-trigger" x-ref="trigger"
        x-on:click="open ? close() : show()" x-bind:aria-expanded="open"
        aria-controls="sa-actor-menu" aria-label="Filter by actor">
        <span>Actor</span>
        <strong x-text="label">All actors</strong>
        {!! \App\Core\Filament\HeroiconSvg::html('heroicon-o-chevron-down') !!}
    </button>
    <div id="sa-actor-menu" class="system-activity-page__combobox-menu" x-show="open" x-cloak>
        <input x-ref="search" type="search" x-model="query" x-on:input="active = 0"
            placeholder="Search all actors…" aria-label="Search actors" role="combobox"
            aria-autocomplete="list" aria-controls="sa-actor-options" x-bind:aria-expanded="open"
            x-bind:aria-activedescendant="open && matches.length ? 'sa-actor-option-' + active : null"
            x-on:keydown.arrow-down.prevent="move(1)" x-on:keydown.arrow-up.prevent="move(-1)"
            x-on:keydown.enter.prevent="choose(matches[active])">
        <div id="sa-actor-options" role="listbox" aria-label="Actors" class="system-activity-page__actor-options">
            <template x-for="(item, index) in matches" :key="item.value">
                <button type="button" role="option" tabindex="-1" class="system-activity-page__option"
                    x-bind:id="'sa-actor-option-' + index"
                    x-bind:aria-selected="item.value === String($wire.actorId)"
                    x-bind:class="{ 'system-activity-page__option--active': index === active }"
                    x-on:mousedown.prevent x-on:click="choose(item)" x-text="item.label"></button>
            </template>
        </div>
        <p class="system-activity-page__empty-option" x-show="matches.length === 0" role="status">No actors match. Try another name.</p>
    </div>
</div>
