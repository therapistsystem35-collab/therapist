<x-filament::page>
@include('filament.physio.patients._responsive-utils')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@3.26.0/dist/tabler-icons.min.css">

@php
    $chronicRecords = $records->filter(fn ($r) => filled($r->chronic_disease));
    $allergyRecords = $records->filter(fn ($r) => filled($r->allergies));

    $formatSince = static function ($record): string {
        return $record->since?->format('d M Y') ?? '—';
    };
@endphp

<style>
.mh-page { background: #f9fafb; min-height: 100vh; padding: 16px 32px; }
.mh-breadcrumb { font-size: 12px; color: #9ca3af; margin-bottom: 6px; }
.mh-breadcrumb a { color: #9ca3af; text-decoration: none; }
.mh-title { font-size: 22px; font-weight: 500; color: #111827; margin-bottom: 20px; }
.mh-card { background: #ffffff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 20px 24px; margin-bottom: 12px; }
.mh-card-head { display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; gap: 12px; flex-wrap: wrap; }
.mh-section-label { font-size: 11px; font-weight: 600; letter-spacing: 0.07em; text-transform: uppercase; color: #9CA3AF; margin: 0; }
.mh-btn-primary { font-size: 13px; font-weight: 500; background: #1d4ed8; color: #ffffff; border: none; border-radius: 8px; padding: 7px 16px; cursor: pointer; }
.mh-btn-primary:hover { background: #1e40af; }
.mh-btn-ghost { font-size: 13px; color: #6b7280; background: none; border: none; cursor: pointer; padding: 6px 12px; }
.mh-table { width: 100%; border-collapse: collapse; }
.mh-table th { font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.05em; color: #9CA3AF; padding: 8px 12px; text-align: left; border-bottom: 1px solid #f3f4f6; }
.mh-table td { font-size: 13px; padding: 10px 12px; border-bottom: 1px solid #f3f4f6; vertical-align: middle; }
.mh-table tr:last-child td { border-bottom: none; }
.mh-table tr:hover td { background: #f9fafb; }
.mh-field-label { font-size: 11px; font-weight: 500; letter-spacing: 0.05em; text-transform: uppercase; color: #9CA3AF; margin-bottom: 3px; }
.mh-empty { padding: 32px 16px; text-align: center; font-size: 13px; color: #9ca3af; }
.mh-inp { width: 100%; border: 1px solid #e5e7eb; border-radius: 6px; padding: 6px 8px; font-size: 12px; outline: none; box-sizing: border-box; }
.mh-notes { min-width: 140px; resize: vertical; }
@media (max-width: 768px) {
  .mh-page { padding: 16px; }
  .mh-table-wrap { overflow-x: auto; }
  .mh-table { min-width: 640px; }
}
</style>

<div class="mh-page"
     x-data="{
         patientInfoToast: false,
         patientInfoToastMsg: '',
         saveSubmitting: false,
         updateSubmitting: false,
         deleteSubmitting: false,
         runWire(flag, callback) { return window.tlRunWire(this, flag, callback); },
     }"
     @notify.window="patientInfoToastMsg = $event.detail.message || ''; patientInfoToast = true; clearTimeout(window.__piToastT); window.__piToastT = setTimeout(() => { patientInfoToast = false }, 3000)">

  <div x-show="patientInfoToast" x-cloak
       style="position: fixed; top: 1rem; right: 1rem; z-index: 9999; background-color: #16a34a; color: #ffffff; border-radius: 0.5rem; padding: 0.75rem 1rem; font-size: 0.875rem; box-shadow: 0 10px 15px -3px rgb(0 0 0 / 0.1);"
       x-text="patientInfoToastMsg"></div>

  <p class="mh-breadcrumb truncate max-w-xs md:max-w-none">
    <a href="{{ \Filament\Facades\Filament::getUrl() }}/patients">Patients</a>
    ›
    <a href="{{ \Filament\Facades\Filament::getUrl() }}/patients/profile?patient_id=@eid($patient->id)">{{ $patient->fullName() }}</a>
    › Medical History
  </p>

  <p class="mh-title">Medical History</p>

  {{-- Section 1: Chronic Conditions --}}
  <div class="mh-card">
    <div class="mh-card-head">
      <p class="mh-section-label">Chronic Conditions</p>
      @if (! $showAddForm && ! $editingId)
        <button type="button" class="mh-btn-primary" wire:click="showAdd('chronic')">+ Add condition</button>
      @endif
    </div>

    <div class="mh-table-wrap">
      <table class="mh-table">
        <thead>
          <tr>
            <th style="width:40px;">#</th>
            <th>Condition name</th>
            <th style="width:140px;">Since</th>
            <th>Notes</th>
            <th style="width:120px;"></th>
          </tr>
        </thead>
        <tbody>
          @forelse ($chronicRecords as $index => $record)
            @if ($editingId === $record->id)
              <tr style="background:#f9fafb;">
                <td style="color:#9ca3af;">{{ $index + 1 }}</td>
                <td><input type="text" class="mh-inp" wire:model="editForm_chronic_disease" placeholder="Condition name"></td>
                <td><input type="date" class="mh-inp" wire:model="editForm_since"></td>
                <td><textarea rows="2" class="mh-inp mh-notes" wire:model="editForm_notes" placeholder="Notes"></textarea></td>
                <td>
                  <div style="display:flex;gap:6px;">
                    <button type="button" class="mh-btn-primary" style="font-size:11px;padding:4px 10px;"
                            x-bind:disabled="updateSubmitting"
                            x-on:click="runWire('updateSubmitting', () => $wire.update())">
                      <x-loading.busy-button alpine-busy="updateSubmitting" idle-label="Save" busy-label="Saving…" />
                    </button>
                    <button type="button" class="mh-btn-ghost" style="font-size:11px;" wire:click="cancelEdit">Cancel</button>
                  </div>
                </td>
              </tr>
            @elseif ($deletingId === $record->id)
              <tr style="background:#fef2f2;">
                <td colspan="4" style="color:#dc2626;font-size:13px;">Delete this condition? This cannot be undone.</td>
                <td>
                  <div style="display:flex;gap:6px;">
                    <button type="button" style="font-size:11px;color:#fff;background:#dc2626;border:none;border-radius:6px;padding:4px 10px;cursor:pointer;"
                            x-bind:disabled="deleteSubmitting"
                            x-on:click="runWire('deleteSubmitting', () => $wire.delete())">
                      <x-loading.busy-button alpine-busy="deleteSubmitting" idle-label="Delete" busy-label="Deleting…" />
                    </button>
                    <button type="button" class="mh-btn-ghost" style="font-size:11px;" wire:click="cancelDelete">Cancel</button>
                  </div>
                </td>
              </tr>
            @else
              <tr>
                <td style="color:#9ca3af;">{{ $index + 1 }}</td>
                <td style="font-weight:500;color:#111827;">{{ $record->chronic_disease }}</td>
                <td>{{ $formatSince($record) }}</td>
                <td>{{ $record->notes ? \Illuminate\Support\Str::limit($record->notes, 80) : '—' }}</td>
                <td>
                  <div style="display:flex;gap:8px;">
                    <button type="button" style="font-size:11px;color:#1d4ed8;background:none;border:none;cursor:pointer;" wire:click="edit({{ $record->id }})">Edit</button>
                    <button type="button" style="font-size:11px;color:#dc2626;background:none;border:none;cursor:pointer;" wire:click="confirmDelete({{ $record->id }})">Delete</button>
                  </div>
                </td>
              </tr>
            @endif
          @empty
            @if (! $showAddForm)
              <tr><td colspan="5" class="mh-empty">No chronic conditions recorded yet.</td></tr>
            @endif
          @endforelse

          @if ($showAddForm && $activeSection === 'chronic')
            <tr style="background:#f0f9ff;" wire:key="add-chronic-row">
              <td style="color:#9ca3af;">{{ $chronicRecords->count() + 1 }}</td>
              <td>
                <input type="text" class="mh-inp" wire:model.blur="form_chronic_disease" placeholder="Condition name">
                @error('form_chronic_disease')<p style="font-size:11px;color:#dc2626;margin-top:4px;">{{ $message }}</p>@enderror
              </td>
              <td><input type="date" class="mh-inp" wire:model.blur="form_since"></td>
              <td><textarea rows="2" class="mh-inp mh-notes" wire:model.blur="form_notes" placeholder="Notes"></textarea></td>
              <td>
                <div style="display:flex;gap:6px;">
                  <button type="button" class="mh-btn-primary" style="font-size:11px;padding:4px 10px;"
                          wire:loading.attr="disabled"
                          wire:target="saveChronicCondition"
                          wire:click="saveChronicCondition">
                    <span wire:loading.remove wire:target="saveChronicCondition">Save</span>
                    <span wire:loading wire:target="saveChronicCondition">Saving…</span>
                  </button>
                  <button type="button" class="mh-btn-ghost" style="font-size:11px;" wire:click="cancelAdd">Cancel</button>
                </div>
              </td>
            </tr>
          @endif
        </tbody>
      </table>
    </div>
  </div>

  {{-- Section 2: Allergies --}}
  <div class="mh-card">
    <div class="mh-card-head">
      <p class="mh-section-label">Allergies</p>
      @if (! $showAddForm && ! $editingId)
        <button type="button" class="mh-btn-primary" wire:click="showAdd('allergy')">+ Add allergy</button>
      @endif
    </div>

    <div class="mh-table-wrap">
      <table class="mh-table">
        <thead>
          <tr>
            <th style="width:40px;">#</th>
            <th>Allergy name</th>
            <th style="width:140px;">Since</th>
            <th>Notes</th>
            <th style="width:120px;"></th>
          </tr>
        </thead>
        <tbody>
          @forelse ($allergyRecords as $index => $record)
            @if ($editingId === $record->id)
              <tr style="background:#f9fafb;">
                <td style="color:#9ca3af;">{{ $index + 1 }}</td>
                <td><input type="text" class="mh-inp" wire:model="editForm_allergies" placeholder="Allergy name"></td>
                <td><input type="date" class="mh-inp" wire:model="editForm_since"></td>
                <td><textarea rows="2" class="mh-inp mh-notes" wire:model="editForm_notes" placeholder="Notes"></textarea></td>
                <td>
                  <div style="display:flex;gap:6px;">
                    <button type="button" class="mh-btn-primary" style="font-size:11px;padding:4px 10px;"
                            x-bind:disabled="updateSubmitting"
                            x-on:click="runWire('updateSubmitting', () => $wire.update())">
                      <x-loading.busy-button alpine-busy="updateSubmitting" idle-label="Save" busy-label="Saving…" />
                    </button>
                    <button type="button" class="mh-btn-ghost" style="font-size:11px;" wire:click="cancelEdit">Cancel</button>
                  </div>
                </td>
              </tr>
            @elseif ($deletingId === $record->id)
              <tr style="background:#fef2f2;">
                <td colspan="4" style="color:#dc2626;font-size:13px;">Delete this allergy? This cannot be undone.</td>
                <td>
                  <div style="display:flex;gap:6px;">
                    <button type="button" style="font-size:11px;color:#fff;background:#dc2626;border:none;border-radius:6px;padding:4px 10px;cursor:pointer;"
                            x-bind:disabled="deleteSubmitting"
                            x-on:click="runWire('deleteSubmitting', () => $wire.delete())">
                      <x-loading.busy-button alpine-busy="deleteSubmitting" idle-label="Delete" busy-label="Deleting…" />
                    </button>
                    <button type="button" class="mh-btn-ghost" style="font-size:11px;" wire:click="cancelDelete">Cancel</button>
                  </div>
                </td>
              </tr>
            @else
              <tr>
                <td style="color:#9ca3af;">{{ $index + 1 }}</td>
                <td style="font-weight:500;color:#111827;">{{ $record->allergies }}</td>
                <td>{{ $formatSince($record) }}</td>
                <td>{{ $record->notes ? \Illuminate\Support\Str::limit($record->notes, 80) : '—' }}</td>
                <td>
                  <div style="display:flex;gap:8px;">
                    <button type="button" style="font-size:11px;color:#1d4ed8;background:none;border:none;cursor:pointer;" wire:click="edit({{ $record->id }})">Edit</button>
                    <button type="button" style="font-size:11px;color:#dc2626;background:none;border:none;cursor:pointer;" wire:click="confirmDelete({{ $record->id }})">Delete</button>
                  </div>
                </td>
              </tr>
            @endif
          @empty
            @if (! $showAddForm)
              <tr><td colspan="5" class="mh-empty">No allergy records yet. Use + Add allergy to record sensitivities.</td></tr>
            @endif
          @endforelse

          @if ($showAddForm && $activeSection === 'allergy')
            <tr style="background:#fff7ed;" wire:key="add-allergy-row">
              <td style="color:#9ca3af;">{{ $allergyRecords->count() + 1 }}</td>
              <td>
                <input type="text" class="mh-inp" wire:model.blur="form_allergies" placeholder="Allergy name">
                @error('form_allergies')<p style="font-size:11px;color:#dc2626;margin-top:4px;">{{ $message }}</p>@enderror
              </td>
              <td><input type="date" class="mh-inp" wire:model.blur="form_since"></td>
              <td><textarea rows="2" class="mh-inp mh-notes" wire:model.blur="form_notes" placeholder="Notes (reaction, severity…)"></textarea></td>
              <td>
                <div style="display:flex;gap:6px;">
                  <button type="button" class="mh-btn-primary" style="font-size:11px;padding:4px 10px;"
                          wire:loading.attr="disabled"
                          wire:target="saveAllergy"
                          wire:click="saveAllergy">
                    <span wire:loading.remove wire:target="saveAllergy">Save</span>
                    <span wire:loading wire:target="saveAllergy">Saving…</span>
                  </button>
                  <button type="button" class="mh-btn-ghost" style="font-size:11px;" wire:click="cancelAdd">Cancel</button>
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
