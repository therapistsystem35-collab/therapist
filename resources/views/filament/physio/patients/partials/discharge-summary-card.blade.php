@if ($case->status === 'closed' && filled($case->discharge_summary))
    <div id="discharge-summary-card" class="pcd-card">
        <p class="pcd-section-label">Discharge summary</p>
        <p class="pcd-info-v pcd-info-v--pre">{{ $case->discharge_summary }}</p>
    </div>
@endif
