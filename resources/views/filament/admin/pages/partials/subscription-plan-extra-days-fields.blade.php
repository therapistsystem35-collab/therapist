{{--
  Plan duration in days (alternative to month billing periods).
  @var string $idPrefix
  @var bool $useAlpine  true = editPlanDraft (Alpine); false = wirePrefix (Livewire)
  @var string|null $wirePrefix  e.g. createData (required when useAlpine is false)
--}}
@php
    $useAlpine = $useAlpine ?? false;
    $wirePrefix = $wirePrefix ?? 'createData';
    $errorPrefix = $useAlpine ? 'editData' : $wirePrefix;
@endphp

<div class="tm-divider"></div>

<div class="tm-section">
    <p class="tm-section__title">Duration in days</p>
    <p class="tm-hint" style="margin: 0 0 0.75rem;">
        Optional alternative to month billing. If set (e.g. 3), this plan lasts that many days.
    </p>
    <div class="tm-grid">
        <div class="tm-field">
            <label for="{{ $idPrefix }}-duration-days" class="tm-label">
                Days
                <span class="tm-hint">Optional · 1–1000</span>
            </label>
            @if ($useAlpine)
                <input
                    id="{{ $idPrefix }}-duration-days"
                    name="duration_days"
                    type="number"
                    min="1"
                    max="1000"
                    step="1"
                    class="tm-input @error('editData.duration_days') is-invalid @enderror"
                    x-model="editPlanDraft.duration_days"
                    placeholder="e.g. 3"
                />
            @else
                <input
                    id="{{ $idPrefix }}-duration-days"
                    name="duration_days"
                    type="number"
                    min="1"
                    max="1000"
                    step="1"
                    class="tm-input @error("{$wirePrefix}.duration_days") is-invalid @enderror"
                    wire:model.blur="{{ $wirePrefix }}.duration_days"
                    placeholder="e.g. 3"
                />
            @endif
            @error("{$errorPrefix}.duration_days")
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>
    </div>
</div>
