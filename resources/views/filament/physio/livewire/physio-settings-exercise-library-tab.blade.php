{{-- Root carries the settings panel wrapper so the page needs only the tab entry and one @livewire line. --}}
<div class="tm-settings-panel tm-tab-section stg-exercise-library" x-show="activeTab === 'exercises'" x-cloak>
    <div class="tm-settings-workspace">
        <div class="tm-settings-main tm-settings-main--narrow">
            <article class="tm-settings-card tm-settings-card--split">
                <header class="tm-settings-card__head">
                    <h2 class="tm-settings-card__title">Exercise library</h2>
                    <p class="tm-settings-card__subtitle">Choose which exercises appear when you assign them to patients.</p>
                </header>
                <div class="tm-settings-card__body">
                    <div class="toggle-row stg-exercise-library__row">
                        <div class="stg-exercise-library__copy">
                            <p id="stg-default-library-label" class="toggle-title">
                                Use the default exercise library                            </p>
                            <p id="stg-default-library-help" class="field-help stg-exercise-library__help">
                                Show the built-in exercises alongside your own.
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

            <article class="tm-settings-card tm-settings-card--split">
                <header class="tm-settings-card__head">
                    <h2 class="tm-settings-card__title">How it works</h2>
                    <p class="tm-settings-card__subtitle">What the switch changes, and what it never touches.</p>
                </header>
                <div class="tm-settings-card__body">
                    <ul class="stg-exercise-library__facts">
                        <li>
                            <span class="stg-exercise-library__fact-title">Switched off</span>
                            Default exercises are hidden from your library and the assign picker, except ones you activate individually.
                        </li>
                        <li>
                            <span class="stg-exercise-library__fact-title">Never affected</span>
                            Your own exercises and existing patient sessions.
                        </li>
                        <li>
                            <span class="stg-exercise-library__fact-title">Remembered</span>
                            Exercises you deactivated one by one stay deactivated when you turn the library back on.
                        </li>
                    </ul>
                    <div class="tm-settings-card__actions">
                        <a class="pcd-btn pcd-btn--secondary pcd-btn--section-edit" href="{{ \App\Filament\Physio\Pages\Exercises::getUrl(panel: 'physio') }}">
                            <span class="pcd-btn__label">Open exercise library</span>
                        </a>
                    </div>
                </div>
            </article>
        </div>
    </div>
</div>
