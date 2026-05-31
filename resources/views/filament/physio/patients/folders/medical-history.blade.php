<x-filament::page>
@include('filament.physio.patients._responsive-utils')
<link rel="stylesheet"
  href="{{ asset('css/filament/Physio/Patient/patientMedicalHistory.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/patientMedicalHistory.css')) }}">

<div class="p-4! md:px-8! md:py-4!" style="background:#f9fafb; min-height:100vh; padding:16px 32px;"
     x-data="{
         patientInfoToast: false,
         patientInfoToastMsg: '',
         saveSubmitting: false,
         updateSubmitting: false,
         deleteSubmitting: false,
         runWire(flag, callback) {
             return window.tlRunWire(this, flag, callback);
         },
     }"
     @notify.window="patientInfoToastMsg = $event.detail.message || ''; patientInfoToast = true; clearTimeout(window.__piToastT); window.__piToastT = setTimeout(() => { patientInfoToast = false }, 3000)">
  <div
    x-show="patientInfoToast"
    x-cloak
    style="position: fixed; top: 1rem; right: 1rem; z-index: 9999; background-color: #16a34a; color: #ffffff; border-radius: 0.5rem; padding: 0.75rem 1rem; font-size: 0.875rem; line-height: 1.25rem; box-shadow: 0 10px 15px -3px rgb(0 0 0 / 0.1);"
    x-text="patientInfoToastMsg"
  ></div>

  {{-- Breadcrumb --}}
  <p class="truncate max-w-xs md:max-w-none" style="font-size:12px; color:#9ca3af; margin-bottom:6px;">
    <a href="{{ \Filament\Facades\Filament::getUrl() }}/patients"
       style="color:#9ca3af; text-decoration:none;">Patients</a>
    ›
    <a href="{{ \Filament\Facades\Filament::getUrl() }}/patients/profile?patient_id=@eid($patient->id)"
       style="color:#9ca3af; text-decoration:none;">
      {{ $patient->fullName() }}
    </a>
    › Medical History
  </p>

  <p class="text-xl! md:text-2xl!" style="font-size:22px; font-weight:500; color:#111827; margin-bottom:20px;">
    Medical History
  </p>

  <div style="background:#ffffff; border:1px solid #e5e7eb;
              border-radius:12px; overflow:hidden;">

    <div class="flex! flex-col md:flex-row md:items-center! md:justify-between! gap-3 p-4! md:p-6!" style="display:flex; justify-content:space-between; align-items:center;
                padding:16px 24px; border-bottom:1px solid #f3f4f6;">
      <p style="font-size:13px; color:#6b7280;">
        {{ $records->count() }} {{ \Illuminate\Support\Str::plural('record', $records->count()) }}
      </p>
      @if(!$showAddForm)
      <button type="button" wire:click="showAdd"
        class="w-full! md:w-auto! min-h-[44px] md:min-h-0"
        style="font-size:13px; font-weight:500; color:#ffffff;
               background:#185FA5; border:none; border-radius:8px;
               padding:8px 16px; cursor:pointer;">
        + Add Record
      </button>
      @endif
    </div>

    <div class="overflow-x-auto">
    <table style="width:100%; border-collapse:collapse; min-width:720px;">
      <thead>
        <tr style="background:#f9fafb; border-bottom:1px solid #f3f4f6;">
          <th style="font-size:11px; color:#9ca3af; text-transform:uppercase;
                     letter-spacing:0.05em; padding:10px 24px;
                     text-align:left; width:40px;">#</th>
          <th style="font-size:11px; color:#9ca3af; text-transform:uppercase;
                     letter-spacing:0.05em; padding:10px 12px; text-align:left;">
            Chronic Disease
          </th>
          <th style="font-size:11px; color:#9ca3af; text-transform:uppercase;
                     letter-spacing:0.05em; padding:10px 12px; text-align:left;">
            Allergies
          </th>
          <th style="font-size:11px; color:#9ca3af; text-transform:uppercase;
                     letter-spacing:0.05em; padding:10px 12px; text-align:left;">
            Family hx
          </th>
          <th style="font-size:11px; color:#9ca3af; text-transform:uppercase;
                     letter-spacing:0.05em; padding:10px 12px; text-align:left;">
            Smoking
          </th>
          <th style="font-size:11px; color:#9ca3af; text-transform:uppercase;
                     letter-spacing:0.05em; padding:10px 12px; text-align:left;">
            Alcohol
          </th>
          <th style="font-size:11px; color:#9ca3af; text-transform:uppercase;
                     letter-spacing:0.05em; padding:10px 12px; text-align:left;">
            Notes
          </th>
          <th style="width:120px;"></th>
        </tr>
      </thead>
      <tbody>

        @forelse($records as $index => $record)

          @if($editingId === $record->id)
          <tr style="background:#f9fafb; border-bottom:1px solid #f3f4f6;">
            <td style="padding:8px 24px; font-size:12px; color:#9ca3af;">
              {{ $index + 1 }}
            </td>
            <td style="padding:8px 12px;">
              <input type="text" wire:model="editForm_chronic_disease"
                placeholder="Chronic disease"
                style="width:100%; border:1px solid #e5e7eb; border-radius:6px;
                       padding:6px 8px; font-size:12px; outline:none;">
            </td>
            <td style="padding:8px 12px;">
              <input type="text" wire:model="editForm_allergies"
                placeholder="Allergies"
                style="width:100%; border:1px solid #e5e7eb; border-radius:6px;
                       padding:6px 8px; font-size:12px; outline:none;">
            </td>
            <td style="padding:8px 12px;">
              <input type="text" wire:model="editForm_family_history"
                placeholder="Family history"
                style="width:100%; border:1px solid #e5e7eb; border-radius:6px;
                       padding:6px 8px; font-size:12px; outline:none;">
            </td>
            <td style="padding:8px 12px;">
              <input type="text" wire:model="editForm_smoking_status"
                placeholder="Status"
                style="width:100%; border:1px solid #e5e7eb; border-radius:6px;
                       padding:6px 8px; font-size:12px; outline:none;">
            </td>
            <td style="padding:8px 12px;">
              <input type="text" wire:model="editForm_alchohol_use"
                placeholder="Usage"
                style="width:100%; border:1px solid #e5e7eb; border-radius:6px;
                       padding:6px 8px; font-size:12px; outline:none;">
            </td>
            <td style="padding:8px 12px;">
              <input type="text" wire:model="editForm_notes"
                placeholder="Notes"
                style="width:100%; border:1px solid #e5e7eb; border-radius:6px;
                       padding:6px 8px; font-size:12px; outline:none;">
            </td>
            <td style="padding:8px 12px;">
              <div style="display:flex; gap:6px;">
                <button type="button"
                        x-bind:disabled="updateSubmitting"
                        x-on:click="runWire('updateSubmitting', () => $wire.update())"
                  style="font-size:11px; color:#ffffff; background:#185FA5;
                         border:none; border-radius:6px;
                         padding:4px 10px; cursor:pointer;">
                  <x-loading.busy-button alpine-busy="updateSubmitting" idle-label="Save" busy-label="Saving…" />
                </button>
                <button type="button" wire:click="cancelEdit"
                  style="font-size:11px; color:#6b7280; background:none;
                         border:none; cursor:pointer;">Cancel</button>
              </div>
            </td>
          </tr>

          @elseif($deletingId === $record->id)
          <tr style="background:#fef2f2; border-bottom:1px solid #f3f4f6;">
            <td colspan="7" style="padding:12px 24px;">
              <p style="font-size:13px; color:#dc2626;">
                Are you sure you want to delete this record?
                This cannot be undone.
              </p>
            </td>
            <td style="padding:12px;">
              <div style="display:flex; gap:6px;">
                <button type="button"
                        x-bind:disabled="deleteSubmitting"
                        x-on:click="runWire('deleteSubmitting', () => $wire.delete())"
                  style="font-size:11px; color:#ffffff; background:#dc2626;
                         border:none; border-radius:6px;
                         padding:4px 10px; cursor:pointer;">
                  <x-loading.busy-button alpine-busy="deleteSubmitting" idle-label="Delete" busy-label="Deleting…" />
                </button>
                <button type="button" wire:click="cancelDelete"
                  style="font-size:11px; color:#6b7280; background:none;
                         border:none; cursor:pointer;">Cancel</button>
              </div>
            </td>
          </tr>

          @else
          <tr style="border-bottom:1px solid #f9fafb;"
              onmouseover="this.style.background='#f9fafb'"
              onmouseout="this.style.background='transparent'">
            <td style="padding:12px 24px; font-size:12px; color:#9ca3af;">
              {{ $index + 1 }}
            </td>
            <td style="padding:12px; font-size:13px; color:#111827; font-weight:500;">
              {{ $record->chronic_disease ?? '—' }}
            </td>
            <td style="padding:12px; font-size:13px; color:#374151;">
              {{ $record->allergies ?? '—' }}
            </td>
            <td style="padding:12px; font-size:13px; color:#374151;">
              {{ $record->family_history ? \Illuminate\Support\Str::limit($record->family_history, 32) : '—' }}
            </td>
            <td style="padding:12px; font-size:13px; color:#374151;">
              {{ $record->smoking_status ?? '—' }}
            </td>
            <td style="padding:12px; font-size:13px; color:#374151;">
              {{ $record->alchohol_use ?? '—' }}
            </td>
            <td style="padding:12px; font-size:13px; color:#374151;">
              {{ $record->notes
                 ? \Illuminate\Support\Str::limit($record->notes, 40)
                 : '—' }}
            </td>
            <td style="padding:12px;">
              <div style="display:flex; gap:8px;">
                <button type="button" wire:click="edit({{ $record->id }})"
                  style="font-size:11px; color:#185FA5; background:none;
                         border:none; cursor:pointer;">Edit</button>
                <button type="button" wire:click="confirmDelete({{ $record->id }})"
                  style="font-size:11px; color:#dc2626; background:none;
                         border:none; cursor:pointer;">Delete</button>
              </div>
            </td>
          </tr>
          @endif

        @empty
          @if(!$showAddForm)
          <tr>
            <td colspan="8"
              style="padding:48px 24px; text-align:center;">
              <p style="font-size:14px; font-weight:500;
                        color:#6b7280; margin-bottom:4px;">
                No medical history records yet.
              </p>
              <p style="font-size:12px; color:#9ca3af;">
                Click + Add Record to add the first entry.
              </p>
            </td>
          </tr>
          @endif
        @endforelse

        @if($showAddForm)
        <tr style="background:#f0f9ff; border-bottom:1px solid #f3f4f6;">
          <td style="padding:8px 24px; font-size:12px; color:#9ca3af;">
            {{ $records->count() + 1 }}
          </td>
          <td style="padding:8px 12px;">
            <input type="text" wire:model="form_chronic_disease"
              placeholder="Chronic disease"
              style="width:100%; border:1px solid #e5e7eb; border-radius:6px;
                     padding:6px 8px; font-size:12px; outline:none;">
          </td>
          <td style="padding:8px 12px;">
            <input type="text" wire:model="form_allergies"
              placeholder="Allergies"
              style="width:100%; border:1px solid #e5e7eb; border-radius:6px;
                     padding:6px 8px; font-size:12px; outline:none;">
          </td>
          <td style="padding:8px 12px;">
            <input type="text" wire:model="form_family_history"
              placeholder="Family history"
              style="width:100%; border:1px solid #e5e7eb; border-radius:6px;
                     padding:6px 8px; font-size:12px; outline:none;">
          </td>
          <td style="padding:8px 12px;">
            <input type="text" wire:model="form_smoking_status"
              placeholder="Status"
              style="width:100%; border:1px solid #e5e7eb; border-radius:6px;
                     padding:6px 8px; font-size:12px; outline:none;">
          </td>
          <td style="padding:8px 12px;">
            <input type="text" wire:model="form_alchohol_use"
              placeholder="Usage"
              style="width:100%; border:1px solid #e5e7eb; border-radius:6px;
                     padding:6px 8px; font-size:12px; outline:none;">
          </td>
          <td style="padding:8px 12px;">
            <input type="text" wire:model="form_notes"
              placeholder="Notes"
              style="width:100%; border:1px solid #e5e7eb; border-radius:6px;
                     padding:6px 8px; font-size:12px; outline:none;">
          </td>
          <td style="padding:8px 12px;">
            <div style="display:flex; gap:6px;">
              <button type="button"
                      x-bind:disabled="saveSubmitting"
                      x-on:click="runWire('saveSubmitting', () => $wire.save())"
                style="font-size:11px; color:#ffffff; background:#185FA5;
                       border:none; border-radius:6px;
                       padding:4px 10px; cursor:pointer;">
                <x-loading.busy-button alpine-busy="saveSubmitting" idle-label="Save" busy-label="Saving…" />
              </button>
              <button type="button" wire:click="cancelAdd"
                style="font-size:11px; color:#6b7280; background:none;
                       border:none; cursor:pointer;">Cancel</button>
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
