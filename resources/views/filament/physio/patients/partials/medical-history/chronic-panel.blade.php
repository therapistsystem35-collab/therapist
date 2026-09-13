  {{-- Tab: Chronic Conditions --}}
  <div
    id="mh-panel-chronic"
    class="mh-tab-panel"
    role="tabpanel"
    aria-labelledby="mh-tab-chronic"
    x-show="activeTab === 'chronic'"
    x-cloak
  >
  <div class="mh-card">
    <div class="mh-card-head">
      <p class="mh-section-label" id="mh-chronic-heading">
        Chronic Conditions
      </p>
      @if (! $mhQuickAddBlocked)
        <button type="button" class="mh-btn-primary" x-on:click="openMhAdd('chronic')">+ Add condition</button>
      @endif
    </div>

    <div class="mh-table-wrap">
      <table class="patient-mobile-table mh-table">
        <thead>
          <tr>
            <th class="w-10">#</th>
            <th class="w-[180px]">Condition name</th>
            <th class="w-[140px]">Since</th>
            <th>Notes</th>
            <th class="w-[190px]"></th>
          </tr>
        </thead>
        <tbody>
          @forelse ($chronicRecords as $index => $record)
            @if ($editingId === $record->id)
              <tr wire:key="chronic-row-{{ $record->id }}-edit" class="bg-gray-50/80 dark:bg-white/[0.03]">
                <td class="text-gray-500 dark:text-gray-400" data-label="#">{{ $this->chronicRowOffset + $index + 1 }}</td>
                <td data-label="Condition name">
                  <div class="mh-field-stack">
                    <input type="text" class="mh-inp" wire:model.live.debounce.200ms="editForm_chronic_disease" maxlength="{{ $this->nameMaxLength() }}" placeholder="Condition name">
                    @error('editForm_chronic_disease')<p class="mh-field-error">{{ $message }}</p>@enderror
                    <x-ui.char-limit-hint :value="$editForm_chronic_disease" :max="$this->nameMaxLength()" />
                  </div>
                </td>
                <td data-label="Since">
                  <input type="date" class="mh-inp" wire:model="editForm_chronic_since" max="{{ $this->sinceDateMax() }}">
                  @error('editForm_chronic_since')<p class="mh-field-error">{{ $message }}</p>@enderror
                </td>
                <td data-label="Notes">
                  <div class="mh-field-stack">
                    <textarea rows="2" class="mh-inp mh-notes" wire:model.live.debounce.200ms="editForm_chronic_notes" maxlength="{{ $this->notesMaxLength() }}" placeholder="Notes"></textarea>
                    @error('editForm_chronic_notes')<p class="mh-field-error">{{ $message }}</p>@enderror
                    <x-ui.char-limit-hint :value="$editForm_chronic_notes" :max="$this->notesMaxLength()" />
                  </div>
                </td>
                <td data-label="Actions">
                  <div class="pcd-row-actions">
                    <button type="button"
                            class="pcd-btn pcd-btn--primary-sm pcd-btn--compact"
                            x-bind:disabled="updateSubmitting"
                            x-on:click="runWire('updateSubmitting', () => $wire.update())">
                      <x-loading.busy-button alpine-busy="updateSubmitting" idle-label="Save" busy-label="Saving…" />
                    </button>
                    <button type="button" class="pcd-btn pcd-btn--ghost pcd-btn--compact" wire:click="cancelEdit">Cancel</button>
                  </div>
                </td>
              </tr>
            @elseif ($deletingId === $record->id)
              <tr wire:key="chronic-row-{{ $record->id }}-delete" class="bg-red-50/80 dark:bg-red-950/20">
                <td colspan="4" class="text-red-600 dark:text-red-400 text-[13px]" data-label="">Delete this condition? This cannot be undone.</td>
                <td data-label="Actions">
                  <div class="pcd-row-actions">
                    <button type="button"
                            class="pcd-btn pcd-btn--danger-solid pcd-btn--compact"
                            x-bind:disabled="deleteSubmitting"
                            x-on:click="runWire('deleteSubmitting', () => $wire.delete())">
                      <x-loading.busy-button alpine-busy="deleteSubmitting" idle-label="Delete" busy-label="Deleting…" />
                    </button>
                    <button type="button" class="pcd-btn pcd-btn--ghost pcd-btn--compact" wire:click="cancelDelete">Cancel</button>
                  </div>
                </td>
              </tr>
            @else
              <tr wire:key="chronic-row-{{ $record->id }}">
                <td class="text-gray-500 dark:text-gray-400" data-label="#">{{ $this->chronicRowOffset + $index + 1 }}</td>
                <td data-label="Condition name">{{ $record->chronic_disease }}</td>
                <td data-label="Since">{{ $this->formatSince($record) }}</td>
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
                            wire:click="edit({{ $record->id }})"
                            aria-label="Edit {{ $record->chronic_disease }}"
                            title="Edit">
                      <x-physio.icon name="pencil" class="pcd-icon" aria-hidden="true" />
                    </button>
                    <button type="button"
                            class="pcd-icon-btn pcd-icon-btn--danger"
                            wire:click="confirmDelete({{ $record->id }})"
                            aria-label="Delete {{ $record->chronic_disease }}"
                            title="Delete">
                      <x-physio.icon name="trash" class="pcd-icon" aria-hidden="true" />
                    </button>
                  </div>
                </td>
              </tr>
            @endif
          @empty
            @if (! ($showAddForm && $activeSection === 'chronic'))
              <tr>
                <td colspan="5" class="mh-empty-row" data-label="">
                  <x-ui.empty-state
                      title="No chronic conditions yet"
                      icon="heart"
                      size="compact"
                  />
                </td>
              </tr>
            @endif
          @endforelse

          @if ($showAddForm && $activeSection === 'chronic')
            <tr class="mh-add-row" wire:key="add-chronic-row">
              <td class="text-gray-500 dark:text-gray-400" data-label="#">{{ $this->chronicRowOffset + count($chronicRecords) + 1 }}</td>
              <td data-label="Condition name">
                <div class="mh-field-stack">
                  <input type="text" class="mh-inp" wire:model.live.debounce.200ms="form_chronic_disease" maxlength="{{ $this->nameMaxLength() }}" placeholder="Condition name">
                  @error('form_chronic_disease')<p class="mh-field-error">{{ $message }}</p>@enderror
                  <x-ui.char-limit-hint :value="$form_chronic_disease" :max="$this->nameMaxLength()" />
                </div>
              </td>
              <td data-label="Since">
                <input type="date" class="mh-inp" wire:model.blur="form_chronic_since" max="{{ $this->sinceDateMax() }}">
                @error('form_chronic_since')<p class="mh-field-error">{{ $message }}</p>@enderror
              </td>
              <td data-label="Notes">
                <div class="mh-field-stack">
                  <textarea rows="2" class="mh-inp mh-notes" wire:model.live.debounce.200ms="form_chronic_notes" maxlength="{{ $this->notesMaxLength() }}" placeholder="Notes"></textarea>
                  @error('form_chronic_notes')<p class="mh-field-error">{{ $message }}</p>@enderror
                  <x-ui.char-limit-hint :value="$form_chronic_notes" :max="$this->notesMaxLength()" />
                </div>
              </td>
              <td data-label="Actions">
                <div class="pcd-row-actions">
                  <button type="button"
                          class="pcd-btn pcd-btn--primary-sm pcd-btn--compact"
                          x-bind:disabled="saveSubmitting"
                          x-on:click="runWire('saveSubmitting', () => $wire.saveChronicCondition())">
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
          'section' => 'chronic',
          'label' => 'Add condition',
      ])
    @endif

    @if ($this->chronicLastPage > 1)
      <div class="mh-table-pagination">
        <x-ui.pagination-numbered
          :total="$this->chronicTotal"
          :per-page="$this->chronicPerPage"
          :current-page="$this->effectiveChronicPage"
          :last-page="$this->chronicLastPage"
          on-page="gotoChronicPage"
          label="conditions"
          :show-summary="false"
        />
      </div>
    @endif
  </div>
  </div>

