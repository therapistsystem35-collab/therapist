<x-filament::page>
    <link href="{{ asset('css/filament/Physio/Pages/templates.css') }}" rel="stylesheet">

    <div class="templates-page">
        <div class="templates-header">
            <div>
                <h1>Template Details</h1>
                <p>View the structure and questions for this reusable template.</p>
            </div>
        </div>

        <div class="template-card">
            <div class="template-card-main">
                <h2 class="template-title">Patient Intake Form</h2>
                <p class="template-description">
                    Collect basic patient details, medical history, and current concerns.
                </p>
                <div class="template-meta">
                    <span>3 questions</span>
                    <span>Used in 24 responses</span>
                </div>
            </div>
            <div class="template-card-actions template-actions">
                <button type="button" class="secondary-btn">Edit Template</button>
                <button type="button" class="secondary-btn">Preview Template</button>
                <button type="button" class="danger-link">Delete Template</button>
            </div>
        </div>

        <div style="margin-top: 24px;">
            <h2 class="template-title" style="margin-bottom: 12px;">Questions</h2>

            <div class="question-card">
                <div class="question-card-header">
                    <div>
                        <p class="question-card-title">Question 1 &mdash; Patient Name</p>
                        <p class="question-card-type">Type: Short Text</p>
                    </div>
                </div>
            </div>

            <div class="question-card">
                <div class="question-card-header">
                    <div>
                        <p class="question-card-title">Question 2 &mdash; Pain Level</p>
                        <p class="question-card-type">Type: Scale (1&ndash;10)</p>
                    </div>
                </div>
            </div>

            <div class="question-card">
                <div class="question-card-header">
                    <div>
                        <p class="question-card-title">Question 3 &mdash; Pain Location</p>
                        <p class="question-card-type">Type: Multiple Choice</p>
                    </div>
                </div>
                <div class="question-options">
                    <div>Shoulder</div>
                    <div>Back</div>
                    <div>Knee</div>
                </div>
            </div>
        </div>
    </div>
</x-filament::page>

