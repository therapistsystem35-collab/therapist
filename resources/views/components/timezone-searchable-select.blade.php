@props([
    'options' => [],
    'selectedId' => '',
    'wireModel' => '',
    'buttonClass' => '',
    'placeholder' => 'Select time zone',
    'searchPlaceholder' => 'Search country or city',
])

<div
    class="flag-select"
    x-data="timezoneSearchableSelect({
        options: @js($options),
        selectedId: @js($selectedId),
        wireModel: @js($wireModel),
        placeholder: @js($placeholder),
    })"
    @keydown.escape.window="open = false; query = ''"
>
    <button
        type="button"
        class="flag-select__trigger {{ $buttonClass }}"
        @click="toggle()"
        x-bind:aria-expanded="open.toString()"
        aria-haspopup="listbox"
    >
        <template x-if="selected">
            <span class="flag-select__trigger-inner">
                <img
                    class="flag-select__flag"
                    x-show="selected.flag"
                    :src="selected.flag"
                    :alt="selected.name"
                    loading="lazy"
                    decoding="async"
                    x-on:error="onFlagError($event)"
                >
                <span class="flag-select__name" x-text="selected.label"></span>
            </span>
        </template>
        <template x-if="! selected">
            <span class="flag-select__placeholder" x-text="placeholder"></span>
        </template>
    </button>

    <div class="flag-select__panel" x-show="open" x-cloak @click.outside="open = false; query = ''">
        <input
            type="search"
            class="flag-select__search"
            x-ref="searchInput"
            x-model="query"
            placeholder="{{ $searchPlaceholder }}"
            autocomplete="off"
            @keydown.escape.stop="open = false; query = ''"
        >
        <div class="flag-select__options">
            <template x-for="option in filteredOptions" :key="option.id">
                <button
                    type="button"
                    class="flag-select__option"
                    x-bind:aria-selected="option.id === selectedValue"
                    @click="choose(option)"
                >
                    <img
                        class="flag-select__flag"
                        x-show="option.flag"
                        :src="option.flag"
                        :alt="option.name"
                        loading="lazy"
                        decoding="async"
                        x-on:error="onFlagError($event)"
                    >
                    <span class="flag-select__option-main" x-text="option.name"></span>
                    <span class="flag-select__option-meta" x-text="option.meta"></span>
                </button>
            </template>
        </div>
    </div>
</div>
