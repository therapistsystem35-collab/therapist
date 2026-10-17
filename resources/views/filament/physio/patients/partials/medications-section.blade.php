{{-- Chronic medication table (Medical History page) --}}
<div class="mh-card" data-unsaved-key="health.medications" data-unsaved-page="1">
  <div class="mh-card-head">
    <p class="mh-section-label" id="mh-medications-heading">
      Chronic medication
    </p>
    @if (! $mhQuickAddBlocked)
      <button type="button" class="mh-btn-primary" wire:click="showAddMedicationForm">+ Add chronic medication</button>
    @endif
  </div>

  <div class="mh-table-wrap">
    <table class="patient-mobile-table mh-table">
      <thead>
        <tr>
          <th class="w-10">#</th>
          <th class="w-[160px]">Chronic medication</th>
          <th class="w-[120px]">Start date</th>
          <th class="w-[120px]">End date</th>
          <th class="w-[160px]">Dose / freq.</th>
          <th class="hidden md:table-cell">Comments</th>
          <th class="w-[190px]"></th>
        </tr>
      </thead>
      <tbody>
        @forelse ($medicationRecords as $index => $medication)
          @if ($this->editingMedicationId === $medication->id)
            <tr wire:key="medication-row-{{ $medication->id }}-edit" class="bg-gray-50/80 dark:bg-white/[0.03]">
              <td class="text-gray-500 dark:text-gray-400" data-label="#">{{ $this->medicationRowOffset + $index + 1 }}</td>
              <td data-label="Chronic medication">
                <input type="text" class="mh-inp" wire:model="medEditForm_name" placeholder="Chronic medication name">
                @error('medEditForm_name')<p class="mh-field-error">{{ $message }}</p>@enderror
              </td>
              <td data-label="Start date">
                <input type="date" class="mh-inp" wire:model="medEditForm_start_date">
                @error('medEditForm_start_date')<p class="mh-field-error">{{ $message }}</p>@enderror
              </td>
              <td data-label="End date">
                <input type="date" class="mh-inp" wire:model="medEditForm_end_date">
                @error('medEditForm_end_date')<p class="mh-field-error">{{ $message }}</p>@enderror
              </td>
              <td data-label="Dose / freq.">
                <input type="text" class="mh-inp" wire:model="medEditForm_dosage" placeholder="e.g. 500mg twice daily">
                @error('medEditForm_dosage')<p class="mh-field-error">{{ $message }}</p>@enderror
              </td>
              <td class="hidden md:table-cell" data-label="Comments">
                <input type="text" class="mh-inp" wire:model="medEditForm_frequency" placeholder="Notes / allergies…">
                @error('medEditForm_frequency')<p class="mh-field-error">{{ $message }}</p>@enderror
              </td>
              <td data-label="Actions">
                <div class="pcd-row-actions">
                  <button type="button"
                          class="pcd-btn pcd-btn--primary-sm pcd-btn--compact"
                          wire:click="updateMedication"
                          wire:loading.attr="disabled"
                          wire:target="updateMedication">
                    <x-loading.busy-button wire-target="updateMedication" idle-label="Save" busy-label="Saving…" />
                  </button>
                  <button type="button" class="pcd-btn pcd-btn--ghost pcd-btn--compact" wire:click="cancelEditMedication" wire:loading.attr="disabled" wire:target="updateMedication">Cancel</button>
                </div>
              </td>
            </tr>
          @elseif ($this->deletingMedicationId === $medication->id)
            <tr wire:key="medication-row-{{ $medication->id }}-delete" class="bg-red-50/80 dark:bg-red-950/20">
              <td colspan="6" data-label="">
                <p class="mh-field-error m-0 text-red-600 dark:text-red-400">
                  Delete <strong>{{ $medication->medicationm_name }}</strong>? This cannot be undone.
                </p>
              </td>
              <td data-label="Actions">
                <div class="pcd-row-actions">
                  <button type="button"
                          class="pcd-btn pcd-btn--danger-solid pcd-btn--compact"
                          wire:click="deleteMedication"
                          wire:loading.attr="disabled"
                          wire:target="deleteMedication">
                    <x-loading.busy-button wire-target="deleteMedication" idle-label="Delete" busy-label="Deleting…" />
                  </button>
                  <button type="button" class="pcd-btn pcd-btn--ghost pcd-btn--compact" wire:click="cancelDeleteMedication" wire:loading.attr="disabled" wire:target="deleteMedication">Cancel</button>
                </div>
              </td>
            </tr>
          @else
            <tr wire:key="medication-row-{{ $medication->id }}">
              <td class="text-gray-500 dark:text-gray-400" data-label="#">{{ $this->medicationRowOffset + $index + 1 }}</td>
              <td data-label="Chronic medication">{{ $medication->medicationm_name }}</td>
              <td data-label="Start date">{{ $medication->start_date?->format('M d, Y') ?? '—' }}</td>
              <td class="{{ $medication->end_date ? 'text-gray-700 dark:text-gray-300' : 'text-gray-400 dark:text-gray-500' }}" data-label="End date">
                {{ $medication->end_date?->format('M d, Y') ?? '—' }}
              </td>
              <td data-label="Dose / freq.">
                {{ $medication->dosage ?? '—' }}
                @if ($medication->frequency)
                  · {{ $medication->frequency }}
                @endif
              </td>
              <td class="hidden md:table-cell text-gray-400 dark:text-gray-500" data-label="Comments">—</td>
              <td data-label="Actions">
                <div class="pcd-row-actions">
                  <button type="button" class="pcd-btn pcd-btn--ghost pcd-btn--compact" wire:click="editMedication({{ (int) $medication->id }})">Edit</button>
                  <button type="button" class="pcd-btn pcd-btn--ghost pcd-btn--compact text-red-600 dark:text-red-400 hover:text-red-700 dark:hover:text-red-300" wire:click="confirmDeleteMedication({{ (int) $medication->id }})">Delete</button>
                </div>
              </td>
            </tr>
          @endif
        @empty
          @if (! $this->showAddMedication)
            <tr>
              <td colspan="7" class="mh-empty-row" data-label="">
                <x-ui.empty-state
                    title="No medications yet"
                    description="Chronic medication records will appear here."
                    icon="beaker"
                    size="compact"
                />
              </td>
            </tr>
          @endif
        @endforelse

        @if ($this->showAddMedication)
          <tr wire:key="add-medication-row" class="mh-add-row">
            <td class="text-gray-500 dark:text-gray-400" data-label="#">{{ $this->medicationRowOffset + $medicationRecords->count() + 1 }}</td>
            <td data-label="Chronic medication">
              <input type="text" class="mh-inp" wire:model="medForm_name" placeholder="Chronic medication name *">
              @error('medForm_name')<p class="mh-field-error">{{ $message }}</p>@enderror
            </td>
            <td data-label="Start date">
              <input type="date" class="mh-inp" wire:model="medForm_start_date">
              @error('medForm_start_date')<p class="mh-field-error">{{ $message }}</p>@enderror
            </td>
            <td data-label="End date">
              <input type="date" class="mh-inp" wire:model="medForm_end_date">
              @error('medForm_end_date')<p class="mh-field-error">{{ $message }}</p>@enderror
            </td>
            <td data-label="Dose / freq.">
              <input type="text" class="mh-inp" wire:model="medForm_dosage" placeholder="e.g. 500mg twice daily">
              @error('medForm_dosage')<p class="mh-field-error">{{ $message }}</p>@enderror
            </td>
            <td class="hidden md:table-cell" data-label="Comments">
              <input type="text" class="mh-inp" wire:model="medForm_frequency" placeholder="Notes / allergies…">
              @error('medForm_frequency')<p class="mh-field-error">{{ $message }}</p>@enderror
            </td>
            <td data-label="Actions">
              <div class="pcd-row-actions">
                <button type="button"
                        class="pcd-btn pcd-btn--primary-sm pcd-btn--compact"
                        wire:click="saveMedication"
                        wire:loading.attr="disabled"
                        wire:target="saveMedication">
                  <x-loading.busy-button wire-target="saveMedication" idle-label="Save" busy-label="Saving…" />
                </button>
                <button type="button" class="pcd-btn pcd-btn--ghost pcd-btn--compact" wire:click="cancelAddMedication" wire:loading.attr="disabled" wire:target="saveMedication">Cancel</button>
              </div>
            </td>
          </tr>
        @endif
      </tbody>
    </table>
  </div>

  @if (! $mhQuickAddBlocked)
    @include('filament.physio.patients.partials.medical-history-quick-add-footer', [
        'wireClick' => 'showAddMedicationForm',
        'label' => 'Add chronic medication',
    ])
  @endif

  @if ($this->medicationLastPage > 1)
    <div class="mh-table-pagination">
      <x-ui.pagination-numbered
        :total="$medicationTotal"
        :per-page="$medicationPerPage"
        :current-page="$this->effectiveMedicationPage"
        :last-page="$this->medicationLastPage"
        on-page="gotoMedicationPage"
        label="medications"
        :show-summary="false"
      />
    </div>
  @endif
</div>
