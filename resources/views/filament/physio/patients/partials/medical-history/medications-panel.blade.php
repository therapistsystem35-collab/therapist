  <div
    id="mh-panel-medications"
    class="mh-tab-panel"
    role="tabpanel"
    aria-labelledby="mh-tab-medications"
    x-show="activeTab === 'medications'"
    x-cloak
  >
  <div class="relative min-h-[120px]">
    <x-loading.section-overlay alpine-show="sectionLoading === 'medications'" variant="spinner" message="Loading records…" />
    @if ($loadedSections['medications'] ?? false)
      @include('filament.physio.patients.partials.medications-section')
    @endif
  </div>
  </div>
