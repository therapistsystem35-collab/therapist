<x-filament::page>
@include('filament.physio.patients._responsive-utils')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@@tabler/icons-webfont@@3.26.0/dist/tabler-icons.min.css">
<link rel="stylesheet" href="{{ asset('css/filament/Physio/Patient/patientCaseDetail.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/patientCaseDetail.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/Physio/Patient/patientSurgicalHistory.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/patientSurgicalHistory.css')) }}">

<div class="sh-page p-4! md:px-8! md:py-4!"
     x-data="{
         saveSubmitting: false,
         updateSubmitting: false,
         deleteSubmitting: false,
         runWire(flag, callback) {
             return window.tlRunWire(this, flag, callback);
         },
     }">

  <x-ui.breadcrumb :items="$this->getPageBreadcrumbItems()" truncate />

  <p class="sh-title">Surgical History</p>

  <div class="sh-card">
    <div class="sh-card-head">
      <p class="sh-section-label">Surgical Records</p>
      @if (! $showAddForm && ! $editingId)
        <button type="button" wire:click="showAdd" class="sh-btn-primary w-full! md:w-auto! min-h-[44px] md:min-h-0">
          + Add Record
        </button>
      @endif
    </div>

    <div class="sh-table-wrap">
      <table class="sh-table">
        <thead>
          <tr>
            <th class="sh-table__num">#</th>
            <th>Surgery name</th>
            <th>Date</th>
            <th>Hospital</th>
            <th>Surgeon</th>
            <th>Notes</th>
            <th class="sh-table__actions"></th>
          </tr>
        </thead>
        <tbody>
          @forelse ($records as $index => $record)
            @if ($editingId === $record->id)
              <tr class="sh-row--edit">
                <td class="sh-table__num sh-table__num--compact">{{ $index + 1 }}</td>
                <td style="padding:8px 12px;">
                  <input type="text" class="sh-inp" wire:model="editForm_surgery_name" placeholder="Surgery name *">
                  @error('editForm_surgery_name')<p class="sh-field-error">{{ $message }}</p>@enderror
                </td>
                <td style="padding:8px 12px;">
                  <input type="date" class="sh-inp" wire:model="editForm_surgery_date">
                  @error('editForm_surgery_date')<p class="sh-field-error">{{ $message }}</p>@enderror
                </td>
                <td style="padding:8px 12px;">
                  <input type="text" class="sh-inp" wire:model="editForm_hospital" placeholder="Hospital">
                </td>
                <td style="padding:8px 12px;">
                  <input type="text" class="sh-inp" wire:model="editForm_surgeon" placeholder="Surgeon">
                </td>
                <td style="padding:8px 12px;">
                  <input type="text" class="sh-inp" wire:model="editForm_notes" placeholder="Notes">
                </td>
                <td style="padding:8px 12px;">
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
              <tr class="sh-row--delete">
                <td colspan="6" class="sh-delete-msg">Delete this record? This cannot be undone.</td>
                <td style="padding:12px;">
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
              <tr>
                <td class="sh-table__num">{{ $index + 1 }}</td>
                <td style="font-weight:500;color:#111827;">{{ $record->surgery_name }}</td>
                <td>{{ $record->surgery_date?->format('M d, Y') ?? '—' }}</td>
                <td>{{ $record->hospital ?? '—' }}</td>
                <td>{{ $record->surgeon ?? '—' }}</td>
                <td>{{ $record->notes ? \Illuminate\Support\Str::limit($record->notes, 40) : '—' }}</td>
                <td>
                  <div class="pcd-row-actions">
                    <button type="button"
                            class="pcd-icon-btn pcd-icon-btn--edit"
                            wire:click="edit({{ $record->id }})"
                            aria-label="Edit {{ $record->surgery_name }}"
                            title="Edit">
                      <x-physio.icon name="pencil" class="pcd-icon" aria-hidden="true" />
                    </button>
                    <button type="button"
                            class="pcd-icon-btn pcd-icon-btn--danger"
                            wire:click="confirmDelete({{ $record->id }})"
                            aria-label="Delete {{ $record->surgery_name }}"
                            title="Delete">
                      <x-physio.icon name="trash" class="pcd-icon" aria-hidden="true" />
                    </button>
                  </div>
                </td>
              </tr>
            @endif
          @empty
            @if (! $showAddForm)
              <tr>
                <td colspan="7" class="sh-empty">
                  <i class="ti ti-cut sh-empty__icon" aria-hidden="true"></i>
                  <p class="sh-empty__title">No surgical history records yet.</p>
                  <p class="sh-empty__desc">Click + Add Record to add the first entry.</p>
                </td>
              </tr>
            @endif
          @endforelse

          @if ($showAddForm)
            <tr class="sh-add-row">
              <td class="sh-table__num sh-table__num--compact">{{ $records->count() + 1 }}</td>
              <td style="padding:8px 12px;">
                <input type="text" class="sh-inp" wire:model="form_surgery_name" placeholder="Surgery name *">
                @error('form_surgery_name')<p class="sh-field-error">{{ $message }}</p>@enderror
              </td>
              <td style="padding:8px 12px;">
                <input type="date" class="sh-inp" wire:model="form_surgery_date">
                @error('form_surgery_date')<p class="sh-field-error">{{ $message }}</p>@enderror
              </td>
              <td style="padding:8px 12px;">
                <input type="text" class="sh-inp" wire:model="form_hospital" placeholder="Hospital">
              </td>
              <td style="padding:8px 12px;">
                <input type="text" class="sh-inp" wire:model="form_surgeon" placeholder="Surgeon">
              </td>
              <td style="padding:8px 12px;">
                <input type="text" class="sh-inp" wire:model="form_notes" placeholder="Notes">
              </td>
              <td style="padding:8px 12px;">
                <div class="pcd-row-actions">
                  <button type="button"
                          class="pcd-btn pcd-btn--primary-sm pcd-btn--compact"
                          x-bind:disabled="saveSubmitting"
                          x-on:click="runWire('saveSubmitting', () => $wire.save())">
                    <x-loading.busy-button alpine-busy="saveSubmitting" idle-label="Save" busy-label="Saving…" />
                  </button>
                  <button type="button" class="pcd-btn pcd-btn--ghost pcd-btn--compact" wire:click="cancelAdd">Cancel</button>
                </div>
              </td>
            </tr>
          @endif
        </tbody>
      </table>
    </div>
  </div>
</div>
</x-filament::page>
