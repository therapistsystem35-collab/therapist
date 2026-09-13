@if ($panel === 'chronic')
  @include('filament.physio.patients.partials.medical-history.chronic-body')
@else
  @include('filament.physio.patients.partials.medical-history.allergy-body')
@endif
