@props([
    'options' => [],
    'selectedIso' => 'LB',
    'renderDial' => false,
    'buttonClass' => '',
    'placeholder' => 'Select',
])

<div
    class="flag-select"
    x-data="flagSearchableSelect({
        options: @js($options),
        selectedIso: @js($selectedIso),
        renderDial: @js((bool) $renderDial),
        placeholder: @js($placeholder),
    })"
    @keydown.escape.window="open = false"
>
    <button type="button" class="flag-select__trigger {{ $buttonClass }}" @click="open = ! open">
        <template x-if="selected">
            <span class="flag-select__trigger-inner">
                <img
                    class="flag-select__flag"
                    :src="selected.flag"
                    :alt="selected.name"
                    loading="lazy"
                    decoding="async"
                    x-on:error="onFlagError($event)"
                >
                <span class="flag-select__dial" x-show="renderDial" x-text="'+' + selected.dial"></span>
                <span class="flag-select__name" x-show="! renderDial" x-text="selected.name"></span>
            </span>
        </template>
        <template x-if="! selected">
            <span class="flag-select__placeholder" x-text="placeholder"></span>
        </template>
    </button>

    <div class="flag-select__panel" x-show="open" x-cloak @click.outside="open = false">
        <input type="search" class="flag-select__search" x-model="query" placeholder="Search">
        <div class="flag-select__options">
            <template x-for="option in filteredOptions" :key="option.iso">
                <button
                    type="button"
                    class="flag-select__option"
                    :class="{ 'flag-select__option--divider-after': showPinnedDivider(option) }"
                    @click="choose(option)"
                >
                    <img
                        class="flag-select__flag"
                        :src="option.flag"
                        :alt="option.name"
                        loading="lazy"
                        decoding="async"
                        x-on:error="onFlagError($event)"
                    >
                    <span class="flag-select__option-main" x-text="option.name"></span>
                    <span class="flag-select__option-meta" x-show="renderDial" x-text="'+' + option.dial"></span>
                </button>
            </template>
        </div>
    </div>
</div>
