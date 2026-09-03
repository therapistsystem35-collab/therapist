<section
    class="therapist-details__subscription-actions"
    aria-labelledby="therapist-quota-limits-heading"
>
    <div class="therapist-details__subscription-actions-head">
        <div>
            <h2 id="therapist-quota-limits-heading" class="therapist-details__section-title">
                Patient quota
            </h2>
            <p class="therapist-details__subscription-actions-hint">
                Manually increase the therapist&apos;s patient limit. Each addition is recorded in the quota history below.
            </p>
        </div>
        <div class="therapist-details__subscription-actions-buttons">
            <button
                type="button"
                class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit"
                x-on:click="quotaLimitModalOpen = true"
            >
                <x-physio.icon name="plus" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                <span class="pcd-btn__label">Add patients</span>
            </button>
        </div>
    </div>

    <div
        class="therapist-details__quota-summary"
        style="display:flex; gap:32px; margin-bottom:20px; padding:16px 0; border-bottom:1px solid #f3f4f6;"
    >
        <div>
            <p class="tsd-stat-label">Patient limit</p>
            <p class="tsd-stat-value">{{ $patientLimitBreakdown }}</p>
            @if ($extraPatients > 0 && ! $planMaxPatientsUnlimited && $planMaxPatients !== null)
                <p class="therapist-details__subscription-actions-hint" style="margin-top:4px;">
                    Plan {{ number_format($planMaxPatients) }} + extra {{ number_format($extraPatients) }}
                    @if ($maxPatients !== null)
                        = {{ number_format($maxPatients) }} total
                    @endif
                </p>
            @endif
        </div>
        <div>
            <p class="tsd-stat-label">Patients in use</p>
            <p class="tsd-stat-value">{{ number_format($totalPatients) }}</p>
        </div>
        <div>
            <p class="tsd-stat-label">Remaining slots</p>
            <p class="tsd-stat-value">
                @if ($planMaxPatientsUnlimited || ($maxPatients !== null && $maxPatients === -1))
                    Unlimited
                @elseif ($maxPatients !== null)
                    {{ number_format(max(0, $maxPatients - $totalPatients)) }}
                @else
                    —
                @endif
            </p>
        </div>
    </div>

    @if ($therapistUserId !== null && $therapistUserId > 0)
        @livewire(
            \App\Filament\Admin\Livewire\TherapistQuotaLimitsTable::class,
            ['therapistUserId' => $therapistUserId],
            key('therapist-quota-limits-table-'.$quotaLimitsTableVersion)
        )
    @endif
</section>
