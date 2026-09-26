{{-- Single root so nested wire:click binds to this island, not the parent page. --}}
<div class="mh-section-island" data-mh-panel="{{ $panel }}">
  @if ($panel === 'chronic')
    @include('filament.physio.patients.partials.medical-history.chronic-body')
  @else
    @include('filament.physio.patients.partials.medical-history.allergy-body')
  @endif
</div>
