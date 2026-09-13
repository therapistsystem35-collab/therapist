<article class="therapist-details__section-card">
    <h2 class="therapist-details__section-title">Information</h2>
    <div class="therapist-details__kv-grid">
        <div class="therapist-details__kv">
            <p class="therapist-details__kv-label">Contact info</p>
            <p class="therapist-details__kv-value">{{ $therapistEmail }}</p>
            <p class="therapist-details__kv-sub">Official email for account and verification communication.</p>
        </div>

        <div class="therapist-details__kv">
            <p class="therapist-details__kv-label">Phone number</p>
            <p class="therapist-details__kv-value">{{ app(\App\Domains\Patients\Support\PhoneDisplayFormatter::class)->format($phone, '—') }}</p>
        </div>

        <div class="therapist-details__kv">
            <p class="therapist-details__kv-label">Registration date</p>
            <p class="therapist-details__kv-value">{{ $registrationDate !== '' ? $registrationDate : '—' }}</p>
        </div>

        <div class="therapist-details__kv">
            <p class="therapist-details__kv-label">Last login</p>
            <p class="therapist-details__kv-value">{{ $lastLoginAt }}</p>
        </div>

        <div class="therapist-details__kv">
            <p class="therapist-details__kv-label">Specialty / category</p>
            <p class="therapist-details__kv-value">{{ $specialty !== '' ? $specialty : '—' }}</p>
        </div>

        <div class="therapist-details__kv">
            <p class="therapist-details__kv-label">Password</p>
            <p class="therapist-details__kv-value">
                <x-admin-masked-password-field :has-password="$therapistHasKnownPassword" />
            </p>
        </div>
    </div>
</article>
