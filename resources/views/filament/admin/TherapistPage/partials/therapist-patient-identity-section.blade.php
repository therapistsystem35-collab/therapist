{{-- Profile tab: admin switch "Can edit patient identity". Saves on change via AdminTherapistProfileTab::setPatientIdentityPermission. --}}
<style>
    .therapist-details__profile-body .therapist-details__identity-card {
        margin-top: 16px;
    }
    .therapist-details__identity-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
    }
    .therapist-details__identity-text {
        min-width: 0;
    }
    .therapist-details__identity-text .therapist-details__kv-sub {
        margin-top: 4px;
    }
    .therapist-details__identity-row > .therapists-page__toggle {
        flex: 0 0 auto;
    }
    @media (max-width: 640px) {
        .therapist-details__identity-row {
            flex-direction: column;
            align-items: flex-start;
        }
    }
</style>

<article class="therapist-details__section-card therapist-details__identity-card">
    <h2 class="therapist-details__section-title">Patient identity</h2>
    <div class="therapist-details__identity-row">
        <div class="therapist-details__identity-text">
            <p class="therapist-details__kv-label" id="td-identity-permission-label">Can edit patient identity</p>
            <p class="therapist-details__kv-sub" id="td-identity-permission-help">Lets this therapist edit name, date of birth, gender, nationality and contact details for patients only they follow.</p>
        </div>
        <x-therapist-active-toggle
            :is-active="$canEditPatientIdentity"
            wire-target="setPatientIdentityPermission"
            activate-label="Allow patient identity edits"
            deactivate-label="Lock patient identity"
            aria-describedby="td-identity-permission-help"
            wire:click="setPatientIdentityPermission({{ $canEditPatientIdentity ? 'false' : 'true' }})"
            data-identity-permission-toggle
        />
    </div>
</article>
