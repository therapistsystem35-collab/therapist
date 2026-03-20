<x-filament::page>
    @assets
        <link href="{{ asset('css/filament/Physio/Pages/templates.css') }}" rel="stylesheet">
    @endassets

    <div class="template-preview-mode">
        <div class="preview-shell">
            <div class="preview-topbar">
                <button type="button" class="secondary-btn preview-back-btn" data-nav-url="{{ url('/physio-dashboard/templates/create') }}">
                    Back to Editor
                </button>
                <span class="preview-mode-badge">Preview Mode</span>
            </div>

            <div class="template-preview">
                <div class="template-preview-header">
                    <p class="templates-eyebrow">Patient Form Preview</p>
                    <h2>Patient Intake Form</h2>
                    <p>See how patients will experience this form before publishing it.</p>
                </div>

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
                        <button type="button">1</button>
                        <button type="button">2</button>
                        <button type="button">3</button>
                        <button type="button">4</button>
                        <button type="button">5</button>
                        <button type="button">6</button>
                        <button type="button">7</button>
                        <button type="button">8</button>
                        <button type="button">9</button>
                        <button type="button">10</button>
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

                <button type="button" class="template-preview-submit">Submit Form</button>
            </div>
        </div>
    </div>
    <script src="{{ asset('js/filament/filament/preview-template.js') }}"></script>
</x-filament::page>

