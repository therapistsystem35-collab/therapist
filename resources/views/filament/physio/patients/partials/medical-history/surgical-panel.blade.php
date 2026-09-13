  <div
    id="mh-panel-surgical"
    class="mh-tab-panel"
    role="tabpanel"
    aria-labelledby="mh-tab-surgical"
    x-show="activeTab === 'surgical'"
    x-cloak
  >
  <div class="mh-card">
    <div class="mh-card-head">
      <p class="mh-section-label" id="mh-surgical-heading">
        Surgical History
      </p>
      @if (! $mhQuickAddBlocked)
        <button type="button" class="mh-btn-primary" x-on:click="openMhAdd('surgical')">+ Add record</button>
      @endif
    </div>

    <div class="relative min-h-[120px]">
      <x-loading.section-overlay alpine-show="sectionLoading === 'surgical'" variant="spinner" message="Loading records…" />

      @if ($loadedSections['surgical'] ?? false)
    <div class="mh-table-wrap">
      <table class="patient-mobile-table mh-table mh-table--surgical">
        <thead>
          <tr>
            <th class="w-10">#</th>
            <th class="w-[160px]">Surgery name</th>
            <th class="w-[140px]">Date</th>
            <th class="w-[140px]">Hospital</th>
            <th class="w-[140px]">Surgeon</th>
            <th>Notes</th>
            <th class="w-[190px]"></th>
          </tr>
        </thead>
        <tbody>
          @forelse ($surgicalRecords as $index => $record)
            @if ($surgicalEditingId === $record->id)
              <tr wire:key="surgical-row-{{ $record->id }}-edit" class="bg-gray-50/80 dark:bg-white/[0.03]">
                <td class="text-gray-500 dark:text-gray-400" data-label="#">{{ $this->surgicalRowOffset + $index + 1 }}</td>
                <td data-label="Surgery name">
                  <div class="mh-field-stack">
                    <input type="text" class="mh-inp" wire:model.live.debounce.200ms="editForm_surgery_name" maxlength="{{ $this->surgicalNameMaxLength() }}" placeholder="Surgery name *">
                    @error('editForm_surgery_name')<p class="mh-field-error">{{ $message }}</p>@enderror
                    <x-ui.char-limit-hint :value="$editForm_surgery_name" :max="$this->surgicalNameMaxLength()" />
                  </div>
                </td>
                <td data-label="Date">
                  <input type="date" class="mh-inp" wire:model="editForm_surgery_date" max="{{ $this->sinceDateMax() }}">
                  @error('editForm_surgery_date')<p class="mh-field-error">{{ $message }}</p>@enderror
                </td>
                <td data-label="Hospital">
                  <div class="mh-field-stack">
                    <input type="text" class="mh-inp" wire:model.live.debounce.200ms="editForm_hospital" maxlength="{{ $this->surgicalHospitalMaxLength() }}" placeholder="Hospital">
                    @error('editForm_hospital')<p class="mh-field-error">{{ $message }}</p>@enderror
                  </div>
                </td>
                <td data-label="Surgeon">
                  <div class="mh-field-stack">
                    <input type="text" class="mh-inp" wire:model.live.debounce.200ms="editForm_surgeon" maxlength="{{ $this->surgicalSurgeonMaxLength() }}" placeholder="Surgeon">
                    @error('editForm_surgeon')<p class="mh-field-error">{{ $message }}</p>@enderror
                  </div>
                </td>
                <td data-label="Notes">
                  <div class="mh-field-stack">
                    <textarea rows="2" class="mh-inp mh-notes" wire:model.live.debounce.200ms="editForm_surgical_notes" maxlength="{{ $this->surgicalNotesMaxLength() }}" placeholder="Notes"></textarea>
                    @error('editForm_surgical_notes')<p class="mh-field-error">{{ $message }}</p>@enderror
                    <x-ui.char-limit-hint :value="$editForm_surgical_notes" :max="$this->surgicalNotesMaxLength()" />
                  </div>
                </td>
                <td data-label="Actions">
                  <div class="pcd-row-actions">
                    <button type="button"
                            class="pcd-btn pcd-btn--primary-sm pcd-btn--compact"
                            x-bind:disabled="updateSubmitting"
                            x-on:click="runWire('updateSubmitting', () => $wire.updateSurgical())">
                      <x-loading.busy-button alpine-busy="updateSubmitting" idle-label="Save" busy-label="Saving…" />
                    </button>
                    <button type="button" class="pcd-btn pcd-btn--ghost pcd-btn--compact" wire:click="cancelEditSurgical">Cancel</button>
                  </div>
                </td>
              </tr>
            @elseif ($surgicalDeletingId === $record->id)
              <tr wire:key="surgical-row-{{ $record->id }}-delete" class="bg-red-50/80 dark:bg-red-950/20">
                <td colspan="6" class="text-red-600 dark:text-red-400 text-[13px]" data-label="">Delete this surgical record? This cannot be undone.</td>
                <td data-label="Actions">
                  <div class="pcd-row-actions">
                    <button type="button"
                            class="pcd-btn pcd-btn--danger-solid pcd-btn--compact"
                            x-bind:disabled="deleteSubmitting"
                            x-on:click="runWire('deleteSubmitting', () => $wire.deleteSurgical())">
                      <x-loading.busy-button alpine-busy="deleteSubmitting" idle-label="Delete" busy-label="Deleting…" />
                    </button>
                    <button type="button" class="pcd-btn pcd-btn--ghost pcd-btn--compact" wire:click="cancelDeleteSurgical">Cancel</button>
                  </div>
                </td>
              </tr>
            @else
              <tr wire:key="surgical-row-{{ $record->id }}">
                <td class="text-gray-500 dark:text-gray-400" data-label="#">{{ $this->surgicalRowOffset + $index + 1 }}</td>
                <td data-label="Surgery name">{{ $record->surgery_name }}</td>
                <td data-label="Date">{{ $record->surgery_date?->format('d M Y') ?? '—' }}</td>
                <td data-label="Hospital">{{ $record->hospital ?? '—' }}</td>
                <td data-label="Surgeon">{{ $record->surgeon ?? '—' }}</td>
                <td data-label="Notes">
                  @if (filled($record->notes))
                    <x-ui.truncated-notes :text="$record->notes" />
                  @else
                    <span class="mh-notes-preview mh-notes-preview--empty">—</span>
                  @endif
                </td>
                <td data-label="Actions">
                  <div class="pcd-row-actions">
                    <button type="button"
                            class="pcd-icon-btn pcd-icon-btn--edit"
                            wire:click="editSurgical({{ $record->id }})"
                            aria-label="Edit {{ $record->surgery_name }}"
                            title="Edit">
                      <x-physio.icon name="pencil" class="pcd-icon" aria-hidden="true" />
                    </button>
                    <button type="button"
                            class="pcd-icon-btn pcd-icon-btn--danger"
                            wire:click="confirmDeleteSurgical({{ $record->id }})"
                            aria-label="Delete {{ $record->surgery_name }}"
                            title="Delete">
                      <x-physio.icon name="trash" class="pcd-icon" aria-hidden="true" />
                    </button>
                  </div>
                </td>
              </tr>
            @endif
          @empty
            @if (! ($showAddForm && $activeSection === 'surgical'))
              <tr>
                <td colspan="7" class="mh-empty-row" data-label="">
                  <x-ui.empty-state
                      title="No surgical records yet"
                      icon="scissors"
                      size="compact"
                  />
                </td>
              </tr>
            @endif
          @endforelse

          @if ($showAddForm && $activeSection === 'surgical')
            <tr class="mh-add-row" wire:key="add-surgical-row">
              <td class="text-gray-500 dark:text-gray-400" data-label="#">{{ $this->surgicalRowOffset + count($surgicalRecords) + 1 }}</td>
              <td data-label="Surgery name">
                <div class="mh-field-stack">
                  <input type="text" class="mh-inp" wire:model.live.debounce.200ms="form_surgery_name" maxlength="{{ $this->surgicalNameMaxLength() }}" placeholder="Surgery name *">
                  @error('form_surgery_name')<p class="mh-field-error">{{ $message }}</p>@enderror
                  <x-ui.char-limit-hint :value="$form_surgery_name" :max="$this->surgicalNameMaxLength()" />
                </div>
              </td>
              <td data-label="Date">
                <input type="date" class="mh-inp" wire:model.blur="form_surgery_date" max="{{ $this->sinceDateMax() }}">
                @error('form_surgery_date')<p class="mh-field-error">{{ $message }}</p>@enderror
              </td>
              <td data-label="Hospital">
                <div class="mh-field-stack">
                  <input type="text" class="mh-inp" wire:model.live.debounce.200ms="form_hospital" maxlength="{{ $this->surgicalHospitalMaxLength() }}" placeholder="Hospital">
                  @error('form_hospital')<p class="mh-field-error">{{ $message }}</p>@enderror
                </div>
              </td>
              <td data-label="Surgeon">
                <div class="mh-field-stack">
                  <input type="text" class="mh-inp" wire:model.live.debounce.200ms="form_surgeon" maxlength="{{ $this->surgicalSurgeonMaxLength() }}" placeholder="Surgeon">
                  @error('form_surgeon')<p class="mh-field-error">{{ $message }}</p>@enderror
                </div>
              </td>
              <td data-label="Notes">
                <div class="mh-field-stack">
                  <textarea rows="2" class="mh-inp mh-notes" wire:model.live.debounce.200ms="form_surgical_notes" maxlength="{{ $this->surgicalNotesMaxLength() }}" placeholder="Notes"></textarea>
                  @error('form_surgical_notes')<p class="mh-field-error">{{ $message }}</p>@enderror
                  <x-ui.char-limit-hint :value="$form_surgical_notes" :max="$this->surgicalNotesMaxLength()" />
                </div>
              </td>
              <td data-label="Actions">
                <div class="pcd-row-actions">
                  <button type="button"
                          class="pcd-btn pcd-btn--primary-sm pcd-btn--compact"
                          x-bind:disabled="saveSubmitting"
                          x-on:click="runWire('saveSubmitting', () => $wire.saveSurgical())">
                    <x-loading.busy-button alpine-busy="saveSubmitting" idle-label="Save" busy-label="Saving…" />
                  </button>
                  <button type="button" class="pcd-btn pcd-btn--ghost pcd-btn--compact" x-on:click="cancelMhAdd()">Cancel</button>
                </div>
              </td>
            </tr>
          @endif
        </tbody>
      </table>
    </div>

    @if (! $mhQuickAddBlocked)
      @include('filament.physio.patients.partials.medical-history-quick-add-footer', [
          'section' => 'surgical',
          'label' => 'Add record',
      ])
    @endif

    @if ($this->surgicalLastPage > 1)
      <div class="mh-table-pagination">
        <x-ui.pagination-numbered
          :total="$surgicalTotal"
          :per-page="$surgicalPerPage"
          :current-page="$this->effectiveSurgicalPage"
          :last-page="$this->surgicalLastPage"
          on-page="gotoSurgicalPage"
          label="records"
          :show-summary="false"
        />
      </div>
    @endif
      @endif
    </div>
  </div>
  </div>
