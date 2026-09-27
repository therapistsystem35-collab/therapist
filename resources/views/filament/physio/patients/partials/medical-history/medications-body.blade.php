  <div class="relative min-h-[120px]">
    <x-loading.section-overlay alpine-show="sectionLoading === 'medications'" variant="spinner" message="Loading records…" />
    @if ($loadedSections['medications'] ?? false)
      @include('filament.physio.patients.partials.medications-section')
    @endif
  </div>
  
