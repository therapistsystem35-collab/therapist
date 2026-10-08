@php
    $cases = $this->paginatedCases;
    $casesTotal = $this->casesTotal;
    $hasAnyCases = $this->cases->isNotEmpty();
    $isSearching = trim($this->search) !== '';
    $rowOffset = ($this->effectivePage - 1) * $this->perPage;
@endphp

<div class="cl-toolbar">
  <div class="cl-search">
    <x-heroicon-o-magnifying-glass class="cl-search__icon" aria-hidden="true" />
    <input
      type="search"
      wire:model.live.debounce.300ms="search"
      placeholder="Search by case title…"
      autocomplete="off"
      aria-label="Search cases by title"
    />
  </div>
  <div class="cl-toolbar__actions">
    <button
      type="button"
      class="pp-btn-primary"
      x-on:click="openCreateCaseModal()"
    >
      <x-physio.icon name="plus" class="pp-icon pp-icon--sm" aria-hidden="true" /> New case
    </button>
    <button
      type="button"
      class="pp-info-chevron pp-info-chevron--open cl-toolbar__collapse"
      :class="{ 'pp-info-chevron--open': casesOpen }"
      x-on:click="casesOpen = !casesOpen"
      :aria-expanded="casesOpen.toString()"
      aria-controls="pp-cases-body"
      aria-label="Toggle cases list"
    >
      <x-physio.icon name="chevron-down" class="pp-icon pp-icon--sm" />
    </button>
  </div>
</div>

<div
  id="pp-cases-body"
  class="pp-info-collapse pp-info-collapse--open"
  :class="{ 'pp-info-collapse--open': casesOpen }"
  x-bind:inert="!casesOpen"
  role="region"
  aria-label="Cases list"
>
  <div class="pp-info-collapse__inner">
{{-- Table (desktop / tablet) --}}
<table class="cl-table hidden md:table w-full border-collapse">
  <thead>
    <tr>
      <th class="pl-6 w-10">#</th>
      <th>Case title</th>
      <th>Body area</th>
      <th>Severity</th>
      <th>Assessment</th>
      <th>Status</th>
      <th>Start date</th>
      <th class="w-[88px]"></th>
    </tr>
  </thead>
  <tbody>
    @forelse($cases as $index => $case)
    @php
      $caseDetailUrl = \App\Filament\Physio\Patients\Pages\PatientCaseDetail::getUrl([
          'patient_id' => $this->encryptedPatientId,
          'case_id' => \App\Core\Support\EncryptedId::encode((int) $case->id),
      ], panel: 'physio');
    @endphp
    <tr
      wire:key="case-row-{{ $case->id }}"
      class="cl-table__row cl-table__row--clickable{{ $case->status !== 'active' ? ' cl-table__row--inactive' : '' }}"
      role="link"
      tabindex="0"
      data-href="{{ $caseDetailUrl }}"
      aria-label="View case {{ $case->title ?? $case->id }}"
      x-on:click="if (! $event.target.closest('a, button')) { window.Livewire ? Livewire.navigate($el.dataset.href) : (window.location.href = $el.dataset.href) }"
      x-on:keydown.enter.prevent="window.Livewire ? Livewire.navigate($el.dataset.href) : (window.location.href = $el.dataset.href)"
      x-on:keydown.space.prevent="window.Livewire ? Livewire.navigate($el.dataset.href) : (window.location.href = $el.dataset.href)"
    >

      <td class="py-3.5 px-6 text-xs text-gray-500 dark:text-gray-400">
        {{ $rowOffset + $index + 1 }}
      </td>

      <td class="py-3.5 px-3">
        <p class="text-[13px] font-medium text-gray-900 dark:text-white">
          {{ $case->title ?? '—' }}
        </p>
        @if($case->cause)
          <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
            {{ $case->cause }}
          </p>
        @endif
      </td>

      <td class="py-3.5 px-3 text-[13px] text-gray-900 dark:text-white">
        {{ $case->body_area ?: '—' }}
      </td>

      <td class="py-3.5 px-3 text-[13px] text-gray-900 dark:text-white">
        @if($case->severity === 'severe')
          Severe
        @elseif($case->severity === 'moderate')
          Moderate
        @elseif($case->severity === 'mild')
          Mild
        @else
          —
        @endif
      </td>

      <td class="py-3.5 px-3 text-[13px] text-gray-900 dark:text-white">
        @if(\App\Domains\Templates\Support\PhysicalExamSystemTemplates::isCompleted($case->formEntries))
          Done
        @else
          Pending
        @endif
      </td>

      <td class="py-3.5 px-3">
        @if($case->status === 'active')
          <span class="pp-case-status pp-case-status--active inline-flex items-center gap-1.5 text-xs font-medium">
            <span class="pp-case-status__dot size-1.5 rounded-full inline-block"></span>
            Active
          </span>
        @elseif($case->status === 'on_hold')
          <span class="inline-flex items-center gap-1.5 text-xs font-medium text-amber-700 dark:text-amber-400">
            <span class="size-1.5 rounded-full bg-amber-500 inline-block"></span>
            On Hold
          </span>
        @else
          <span class="inline-flex items-center gap-1.5 text-xs font-medium text-gray-500 dark:text-gray-400">
            <span class="size-1.5 rounded-full bg-gray-400 inline-block"></span>
            Closed
          </span>
        @endif
      </td>

      <td class="py-3.5 px-3 text-[13px] text-gray-900 dark:text-white">
        {{ $case->injury_date?->format('M d, Y') ?? '—' }}
      </td>

      <td class="py-3.5 pr-6 pl-3">
        <div class="cl-row-actions">
          @unless ($case->status === 'closed')
          <button type="button"
                  class="cl-icon-btn"
                  aria-label="Edit case"
                  title="Edit case"
                  x-on:click.stop="openEditCaseModal({{ $case->id }})">
            <x-physio.icon name="pencil" class="pp-icon" aria-hidden="true" />
          </button>
          @endunless
          <a href="{{ $caseDetailUrl }}"
             wire:navigate
             class="cl-icon-btn cl-icon-btn--view"
             aria-label="View case details"
             title="View case details"
             x-on:click.stop>
            <x-physio.icon name="eye" class="pp-icon" aria-hidden="true" />
          </a>
        </div>
      </td>

    </tr>
    @empty
    <tr>
      <td colspan="8">
        @if ($isSearching && $hasAnyCases)
          <x-ui.empty-state
              title="No cases match your search"
              description="Try a different title or clear the search field."
              icon="magnifying-glass"
              size="compact"
          />
        @else
          <x-ui.empty-state
              title="No cases yet"
              description="Open a new case to start tracking this patient's injury or rehabilitation episode."
              icon="folder"
              size="compact"
          />
        @endif
      </td>
    </tr>
    @endforelse
  </tbody>
</table>

{{-- Mobile card list --}}
<div class="block md:hidden divide-y divide-gray-100">
  @forelse($cases as $index => $case)
    @php
      $caseDetailUrl = \App\Filament\Physio\Patients\Pages\PatientCaseDetail::getUrl([
          'patient_id' => $this->encryptedPatientId,
          'case_id' => \App\Core\Support\EncryptedId::encode((int) $case->id),
      ], panel: 'physio');
    @endphp
    <div
      wire:key="case-card-{{ $case->id }}"
      class="cl-case-card cl-case-card--clickable p-4 flex flex-col gap-2{{ $case->status !== 'active' ? ' cl-case-card--inactive' : '' }}"
      role="link"
      tabindex="0"
      data-href="{{ $caseDetailUrl }}"
      aria-label="View case {{ $case->title ?? $case->id }}"
      x-on:click="if (! $event.target.closest('a, button')) { window.Livewire ? Livewire.navigate($el.dataset.href) : (window.location.href = $el.dataset.href) }"
      x-on:keydown.enter.prevent="window.Livewire ? Livewire.navigate($el.dataset.href) : (window.location.href = $el.dataset.href)"
      x-on:keydown.space.prevent="window.Livewire ? Livewire.navigate($el.dataset.href) : (window.location.href = $el.dataset.href)"
    >
      <div class="flex items-start justify-between gap-3">
        <div class="flex-1 min-w-0">
          <p class="text-sm font-medium text-gray-900 truncate">{{ $case->title ?? '—' }}</p>
          @if($case->cause)
            <p class="text-xs text-gray-400 mt-0.5 truncate">{{ $case->cause }}</p>
          @endif
        </div>
        @if($case->status === 'active')
          <span class="pp-case-status pp-case-status--active flex-shrink-0 inline-flex items-center gap-1.5 text-xs font-medium">
            <span class="pp-case-status__dot w-2 h-2 rounded-full inline-block"></span>
            Active
          </span>
        @elseif($case->status === 'on_hold')
          <span class="flex-shrink-0 inline-flex items-center gap-1.5 text-xs font-medium text-amber-700">
            <span class="w-2 h-2 rounded-full bg-amber-500 inline-block"></span>
            On Hold
          </span>
        @else
          <span class="flex-shrink-0 inline-flex items-center gap-1.5 text-xs font-medium text-gray-500">
            <span class="w-2 h-2 rounded-full bg-gray-400 inline-block"></span>
            Closed
          </span>
        @endif
      </div>

      <div class="flex flex-wrap gap-x-3 gap-y-1 items-center text-xs text-gray-600">
        @if($case->body_area)
          <span>{{ $case->body_area }}</span>
        @endif
        @if($case->severity === 'severe')
          <span>Severe</span>
        @elseif($case->severity === 'moderate')
          <span>Moderate</span>
        @elseif($case->severity === 'mild')
          <span>Mild</span>
        @endif
        <span class="text-gray-500 ml-auto">
          {{ $case->injury_date?->format('M d, Y') ?? '—' }}
        </span>
      </div>

      <div class="cl-row-actions justify-end!">
        @unless ($case->status === 'closed')
        <button type="button"
                class="cl-icon-btn min-h-[44px]! min-w-[44px]!"
                aria-label="Edit case"
                title="Edit case"
                x-on:click.stop="openEditCaseModal({{ $case->id }})">
          <x-physio.icon name="pencil" class="pp-icon" aria-hidden="true" />
        </button>
        @endunless
        <a href="{{ $caseDetailUrl }}"
           wire:navigate
           class="cl-icon-btn cl-icon-btn--view min-h-[44px]! min-w-[44px]!"
           aria-label="View case details"
           title="View case details"
           x-on:click.stop>
          <x-physio.icon name="eye" class="pp-icon" aria-hidden="true" />
        </a>
      </div>
    </div>
  @empty
    @if ($isSearching && $hasAnyCases)
      <x-ui.empty-state
          title="No cases match your search"
          description="Try a different title or clear the search field."
          icon="magnifying-glass"
          size="compact"
      />
    @else
      <x-ui.empty-state
          title="No cases yet"
          description="Click + New Case to create the first case for this patient."
          icon="folder"
          size="compact"
      />
    @endif
  @endforelse
</div>

<div class="cl-pagination">
  <x-ui.pagination-numbered
    :total="$casesTotal"
    :per-page="$this->perPage"
    :current-page="$this->effectivePage"
    :last-page="$this->casesLastPage"
    label="cases"
  />
</div>
  </div>
</div>
