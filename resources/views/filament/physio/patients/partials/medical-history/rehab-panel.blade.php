  <div
    id="mh-panel-rehab"
    class="mh-tab-panel"
    role="tabpanel"
    aria-labelledby="mh-tab-rehab"
    x-show="activeTab === 'rehab'"
    x-cloak
  >
  <div class="mh-card">
    <div class="mh-card-head">
      <p class="mh-section-label" id="mh-rehab-heading">
        Previous Rehabilitation
      </p>
      @if (! $mhQuickAddBlocked)
        <button type="button" class="mh-btn-primary" x-on:click="openMhAdd('rehab')">+ Add record</button>
      @endif
    </div>

    <div class="relative min-h-[120px]">
      <x-loading.section-overlay alpine-show="sectionLoading === 'rehab'" variant="spinner" message="Loading records…" />

      @if ($loadedSections['rehab'] ?? false)
    <div class="mh-table-wrap">
      <table class="patient-mobile-table mh-table mh-table--rehab">
        <thead>
          <tr>
            <th class="w-10">#</th>
            <th class="w-[160px]">Condition</th>
            <th class="w-[140px]">Treatment type</th>
            <th class="w-[100px]">Duration</th>
            <th class="w-[140px]">Clinic / facility</th>
            <th>Notes</th>
            <th class="w-[190px]"></th>
          </tr>
        </thead>
        <tbody>
          @forelse ($rehabRecords as $index => $record)
            @if ($rehabEditingId === $record->id)
              <tr wire:key="rehab-row-{{ $record->id }}-edit" class="bg-gray-50/80 dark:bg-white/[0.03]">
                <td class="text-gray-500 dark:text-gray-400" data-label="#">{{ $this->rehabRowOffset + $index + 1 }}</td>
                <td data-label="Condition">
                  <div class="mh-field-stack">
                    <input type="text" class="mh-inp" wire:model.live.debounce.200ms="editForm_condition" maxlength="{{ $this->rehabConditionMaxLength() }}" placeholder="Condition *">
                    @error('editForm_condition')<p class="mh-field-error">{{ $message }}</p>@enderror
                    <x-ui.char-limit-hint :value="$editForm_condition" :max="$this->rehabConditionMaxLength()" />
                  </div>
                </td>
                <td data-label="Treatment type">
                  <div class="mh-field-stack">
                    <input type="text" class="mh-inp" wire:model.live.debounce.200ms="editForm_treatment_type" maxlength="{{ $this->rehabTreatmentTypeMaxLength() }}" placeholder="Treatment type">
                    @error('editForm_treatment_type')<p class="mh-field-error">{{ $message }}</p>@enderror
                  </div>
                </td>
                <td data-label="Duration">
                  <div class="mh-field-stack">
                    <input type="text" class="mh-inp" wire:model.live.debounce.200ms="editForm_duration" maxlength="{{ $this->rehabDurationMaxLength() }}" placeholder="Duration">
                    @error('editForm_duration')<p class="mh-field-error">{{ $message }}</p>@enderror
                  </div>
                </td>
                <td data-label="Clinic / facility">
                  <div class="mh-field-stack">
                    <input type="text" class="mh-inp" wire:model.live.debounce.200ms="editForm_clinic" maxlength="{{ $this->rehabClinicMaxLength() }}" placeholder="Clinic / facility">
                    @error('editForm_clinic')<p class="mh-field-error">{{ $message }}</p>@enderror
                  </div>
                </td>
                <td data-label="Notes">
                  <div class="mh-field-stack">
                    <textarea rows="2" class="mh-inp mh-notes" wire:model.live.debounce.200ms="editForm_rehab_notes" maxlength="{{ $this->rehabNotesMaxLength() }}" placeholder="Notes"></textarea>
                    @error('editForm_rehab_notes')<p class="mh-field-error">{{ $message }}</p>@enderror
                    <x-ui.char-limit-hint :value="$editForm_rehab_notes" :max="$this->rehabNotesMaxLength()" />
                  </div>
                </td>
                <td data-label="Actions">
                  <div class="pcd-row-actions">
                    <button type="button"
                            class="pcd-btn pcd-btn--primary-sm pcd-btn--compact"
                            x-bind:disabled="updateSubmitting"
                            x-on:click="runWire('updateSubmitting', () => $wire.updateRehab())">
                      <x-loading.busy-button alpine-busy="updateSubmitting" idle-label="Save" busy-label="Saving…" />
                    </button>
                    <button type="button" class="pcd-btn pcd-btn--ghost pcd-btn--compact" wire:click="cancelEditRehab">Cancel</button>
                  </div>
                </td>
              </tr>
            @elseif ($rehabDeletingId === $record->id)
              <tr wire:key="rehab-row-{{ $record->id }}-delete" class="bg-red-50/80 dark:bg-red-950/20">
                <td colspan="6" class="text-red-600 dark:text-red-400 text-[13px]" data-label="">Delete this rehabilitation record? This cannot be undone.</td>
                <td data-label="Actions">
                  <div class="pcd-row-actions">
                    <button type="button"
                            class="pcd-btn pcd-btn--danger-solid pcd-btn--compact"
                            x-bind:disabled="deleteSubmitting"
                            x-on:click="runWire('deleteSubmitting', () => $wire.deleteRehab())">
                      <x-loading.busy-button alpine-busy="deleteSubmitting" idle-label="Delete" busy-label="Deleting…" />
                    </button>
                    <button type="button" class="pcd-btn pcd-btn--ghost pcd-btn--compact" wire:click="cancelDeleteRehab">Cancel</button>
                  </div>
                </td>
              </tr>
            @else
              <tr wire:key="rehab-row-{{ $record->id }}">
                <td class="text-gray-500 dark:text-gray-400" data-label="#">{{ $this->rehabRowOffset + $index + 1 }}</td>
                <td data-label="Condition">{{ $record->condition }}</td>
                <td data-label="Treatment type">{{ $record->treatment_type ?? '—' }}</td>
                <td data-label="Duration">{{ $record->duration ?? '—' }}</td>
                <td data-label="Clinic / facility">{{ $record->clinic ?? '—' }}</td>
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
                            wire:click="editRehab({{ $record->id }})"
                            aria-label="Edit {{ $record->condition }}"
                            title="Edit">
                      <x-physio.icon name="pencil" class="pcd-icon" aria-hidden="true" />
                    </button>
                    <button type="button"
                            class="pcd-icon-btn pcd-icon-btn--danger"
                            wire:click="confirmDeleteRehab({{ $record->id }})"
                            aria-label="Delete {{ $record->condition }}"
                            title="Delete">
                      <x-physio.icon name="trash" class="pcd-icon" aria-hidden="true" />
                    </button>
                  </div>
                </td>
              </tr>
            @endif
          @empty
            @if (! ($showAddForm && $activeSection === 'rehab'))
              <tr>
                <td colspan="7" class="mh-empty-row" data-label="">
                  <x-ui.empty-state
                      title="No rehab records yet"
                      icon="arrow-path"
                      size="compact"
                  />
                </td>
              </tr>
            @endif
          @endforelse

          @if ($showAddForm && $activeSection === 'rehab')
            <tr class="mh-add-row" wire:key="add-rehab-row">
              <td class="text-gray-500 dark:text-gray-400" data-label="#">{{ $this->rehabRowOffset + count($rehabRecords) + 1 }}</td>
              <td data-label="Condition">
                <div class="mh-field-stack">
                  <input type="text" class="mh-inp" wire:model.live.debounce.200ms="form_condition" maxlength="{{ $this->rehabConditionMaxLength() }}" placeholder="Condition *">
                  @error('form_condition')<p class="mh-field-error">{{ $message }}</p>@enderror
                  <x-ui.char-limit-hint :value="$form_condition" :max="$this->rehabConditionMaxLength()" />
                </div>
              </td>
              <td data-label="Treatment type">
                <div class="mh-field-stack">
                  <input type="text" class="mh-inp" wire:model.live.debounce.200ms="form_treatment_type" maxlength="{{ $this->rehabTreatmentTypeMaxLength() }}" placeholder="Treatment type">
                  @error('form_treatment_type')<p class="mh-field-error">{{ $message }}</p>@enderror
                </div>
              </td>
              <td data-label="Duration">
                <div class="mh-field-stack">
                  <input type="text" class="mh-inp" wire:model.live.debounce.200ms="form_duration" maxlength="{{ $this->rehabDurationMaxLength() }}" placeholder="Duration">
                  @error('form_duration')<p class="mh-field-error">{{ $message }}</p>@enderror
                </div>
              </td>
              <td data-label="Clinic / facility">
                <div class="mh-field-stack">
                  <input type="text" class="mh-inp" wire:model.live.debounce.200ms="form_clinic" maxlength="{{ $this->rehabClinicMaxLength() }}" placeholder="Clinic / facility">
                  @error('form_clinic')<p class="mh-field-error">{{ $message }}</p>@enderror
                </div>
              </td>
              <td data-label="Notes">
                <div class="mh-field-stack">
                  <textarea rows="2" class="mh-inp mh-notes" wire:model.live.debounce.200ms="form_rehab_notes" maxlength="{{ $this->rehabNotesMaxLength() }}" placeholder="Notes"></textarea>
                  @error('form_rehab_notes')<p class="mh-field-error">{{ $message }}</p>@enderror
                  <x-ui.char-limit-hint :value="$form_rehab_notes" :max="$this->rehabNotesMaxLength()" />
                </div>
              </td>
              <td data-label="Actions">
                <div class="pcd-row-actions">
                  <button type="button"
                          class="pcd-btn pcd-btn--primary-sm pcd-btn--compact"
                          x-bind:disabled="saveSubmitting"
                          x-on:click="runWire('saveSubmitting', () => $wire.saveRehab())">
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
          'section' => 'rehab',
          'label' => 'Add record',
      ])
    @endif

    @if ($this->rehabLastPage > 1)
      <div class="mh-table-pagination">
        <x-ui.pagination-numbered
          :total="$rehabTotal"
          :per-page="$rehabPerPage"
          :current-page="$this->effectiveRehabPage"
          :last-page="$this->rehabLastPage"
          on-page="gotoRehabPage"
          label="records"
          :show-summary="false"
        />
      </div>
    @endif
      @endif
    </div>
  </div>
  </div>

