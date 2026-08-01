@if ($case->status === 'closed' && filled($case->discharge_summary))
    <section id="discharge-summary-card" class="pcd-card pcd-section-card" aria-labelledby="pcd-discharge-heading">
        <div class="pcd-section__head pcd-section__toolbar-row">
            <button
                type="button"
                class="pcd-section__toggle pcd-section__toggle--inline"
                x-on:click="dischargeOpen = !dischargeOpen"
                :aria-expanded="dischargeOpen.toString()"
                aria-controls="pcd-discharge-body"
            >
                <div class="pcd-section__titles">
                    <p id="pcd-discharge-heading" class="pcd-section-label">Discharge summary</p>
                    <p class="pcd-section__sub" x-text="dischargeOpen ? 'Final notes for this closed case' : 'Tap to expand'"></p>
                </div>
            </button>
            <button
                type="button"
                class="pcd-section__chevron"
                :class="{ 'pcd-section__chevron--open': dischargeOpen }"
                x-on:click="dischargeOpen = !dischargeOpen"
                :aria-expanded="dischargeOpen.toString()"
                aria-controls="pcd-discharge-body"
                aria-label="Toggle Discharge summary"
            >
                <x-physio.icon name="chevron-down" class="pcd-icon pcd-icon--sm" />
            </button>
        </div>

        <div
            id="pcd-discharge-body"
            class="pcd-section-collapse"
            :class="{ 'pcd-section-collapse--open': dischargeOpen }"
            x-bind:inert="!dischargeOpen"
            role="region"
            aria-labelledby="pcd-discharge-heading"
        >
            <div class="pcd-section-collapse__inner">
                <div class="pcd-section__body-pad">
                    <p class="pcd-info-v pcd-info-v--pre">{{ $case->discharge_summary }}</p>
                </div>
            </div>
        </div>
    </section>
@endif
