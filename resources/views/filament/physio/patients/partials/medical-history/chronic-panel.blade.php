{{-- Tab: Chronic Conditions --}}
<div
  id="mh-panel-chronic"
  class="mh-tab-panel"
  role="tabpanel"
  aria-labelledby="mh-tab-chronic"
  x-show="activeTab === 'chronic'"
  x-cloak
>
@include('filament.physio.patients.partials.medical-history.chronic-body')
</div>
