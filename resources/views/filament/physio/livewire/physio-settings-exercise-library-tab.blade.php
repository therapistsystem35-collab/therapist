{{-- Root carries the settings panel wrapper so the page needs only the tab entry and one @livewire line. --}}
<div class="tm-settings-panel stg-exercise-library" x-show="activeTab === 'exercises'" x-cloak>
    <div class="tm-settings-workspace">
        <div class="tm-settings-main tm-settings-main--narrow">
            <article class="tm-settings-card">
                <header class="tm-settings-card__head">
                    <h2 class="tm-settings-card__title">Exercise library</h2>
                    <p class="tm-settings-card__subtitle">Choose which exercises appear when you assign them to patients.</p>
                </header>
                <div class="tm-settings-card__body">
                    <div class="toggle-row stg-exercise-library__row">
                        <div class="stg-exercise-library__copy">
                            <p id="stg-default-library-label" class="toggle-title">Use the default exercise library</p>
                            <p id="stg-default-library-help" class="field-help stg-exercise-library__help">
                                When this is off, default library exercises are hidden from your library and the assign
                                picker, except ones you activate individually. Your own exercises and existing patient
                                sessions are not affected. Exercises you deactivated one by one stay deactivated when you
                                turn this back on.
                            </p>
                        </div>
                        <label class="switch">
                            <input
                                type="checkbox"
                                role="switch"
                                aria-labelledby="stg-default-library-label"
                                aria-describedby="stg-default-library-help"
                                wire:model.live="defaultLibraryEnabled"
                                wire:loading.attr="disabled"
                                wire:target="defaultLibraryEnabled"
                            />
                            <span class="slider"></span>
                        </label>
                    </div>
                </div>
            </article>
        </div>
    </div>
</div>
