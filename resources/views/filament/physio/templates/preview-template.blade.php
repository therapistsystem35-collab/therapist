<x-filament::page>
    @push('styles')
        <link href="{{ asset('css/filament/Physio/Pages/templates.css') }}" rel="stylesheet">
        <link href="{{ asset('css/filament/Physio/Pages/template-details.css') }}" rel="stylesheet">
    @endpush

    <div class="templates-page template-preview-page">
        <x-ui.breadcrumb :items="$this->getPageBreadcrumbItems()" truncate />

        <header class="templates-page__header">
            <div>
                <h1 class="templates-page__title">Preview template</h1>
                <p class="templates-page__subtitle">See how patients will experience this form before publishing.</p>
            </div>
        </header>

        <section class="physio-section-card template-preview-card" aria-labelledby="template-preview-form-heading">
            <div class="physio-section-card__head">
                <h2 id="template-preview-form-heading" class="physio-section-card__title">{{ $this->templateName() }}</h2>
                <p class="physio-section-card__subtitle">{{ $this->templateDescription() }}</p>
            </div>

            <div class="template-preview">
                <div class="field-group">
                    <label for="patient-name">Name <span class="required-indicator">*</span></label>
                    <input id="patient-name" type="text" placeholder="Enter patient name">
                </div>

                <div class="field-group">
                    <label>Pain Location <span class="required-indicator">*</span></label>
                    <div class="choice-group">
                        <label class="choice-item">
                            <input type="radio" name="pain_location" value="shoulder">
                            <span>Shoulder</span>
                        </label>
                        <label class="choice-item">
                            <input type="radio" name="pain_location" value="back">
                            <span>Back</span>
                        </label>
                        <label class="choice-item">
                            <input type="radio" name="pain_location" value="knee">
                            <span>Knee</span>
                        </label>
                    </div>
                </div>

                <div class="field-group">
                    <label>Pain Level <span class="required-indicator">*</span></label>
                    <div class="scale-labels">
                        <span>No pain</span>
                        <span>Worst pain</span>
                    </div>
                    <div class="scale-options">
                        @foreach (range(1, 10) as $level)
                            <button type="button">{{ $level }}</button>
                        @endforeach
                    </div>
                </div>

                <div class="field-group">
                    <label>Symptoms</label>
                    <div class="choice-group checkbox-group">
                        <label class="choice-item">
                            <input type="checkbox" name="symptoms[]" value="swelling">
                            <span>Swelling</span>
                        </label>
                        <label class="choice-item">
                            <input type="checkbox" name="symptoms[]" value="stiffness">
                            <span>Stiffness</span>
                        </label>
                        <label class="choice-item">
                            <input type="checkbox" name="symptoms[]" value="weakness">
                            <span>Weakness</span>
                        </label>
                    </div>
                </div>

                <div class="template-preview-footer">
                    <p class="template-preview-note">Submit is disabled in preview mode.</p>
                    <button type="button" class="template-preview-submit" disabled>Submit form</button>
                </div>
            </div>
        </section>
    </div>
</x-filament::page>
