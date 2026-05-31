<x-filament::page>
@include('filament.physio.patients._responsive-utils')
<div class="p-4! md:px-8! md:py-4!" style="background:#f9fafb; min-height:100vh; padding:16px 32px;"
     x-data="{
         toast: false,
         toastMsg: '',
         toastError: false,
         saveDocumentEditSubmitting: false,
         runWire(flag, callback) {
             return window.tlRunWire(this, flag, callback);
         },
     }"
     @notify.window="toastMsg = $event.detail.message; toastError = !!$event.detail.error; toast = true;
       clearTimeout(window.__docToast);
       window.__docToast = setTimeout(() => toast = false, 3000)">
  @if(session('error'))
  <script>
    document.addEventListener('DOMContentLoaded', () => {
      window.dispatchEvent(new CustomEvent('notify', { detail: { message: @js(session('error')), error: true } }));
    });
  </script>
  @endif

  <div x-show="toast" x-cloak
       style="position:fixed; top:20px; right:20px; z-index:100;
              color:#fff; font-size:13px;
              padding:10px 16px; border-radius:8px;
              box-shadow:0 4px 12px rgba(0,0,0,0.15);"
       :style="toastError ? 'background:#dc2626;' : 'background:#16a34a;'"
       x-text="toastMsg">
  </div>

  <p class="truncate max-w-xs md:max-w-none" style="font-size:12px; color:#9ca3af; margin-bottom:6px;">
    <a href="{{ \Filament\Facades\Filament::getUrl() }}/patients"
       style="color:#9ca3af; text-decoration:none;">Patients</a>
    ›
    <a href="{{ \Filament\Facades\Filament::getUrl() }}/patients/profile?patient_id=@eid($patient->id)"
       style="color:#9ca3af; text-decoration:none;">
      {{ $patient->fullName() }}
    </a>
    › Documents
  </p>

  <p class="text-xl! md:text-2xl!" style="font-size:22px; font-weight:500; color:#111827; margin-bottom:20px;">
    Documents
  </p>

  <div style="background:#ffffff; border:1px solid #e5e7eb;
              border-radius:12px; overflow:hidden;">

    <div class="flex! flex-col md:flex-row md:items-center! md:justify-between! gap-3 p-4! md:p-6!" style="display:flex; justify-content:space-between; align-items:center;
                padding:16px 24px; border-bottom:1px solid #f3f4f6;">
      <p style="font-size:13px; color:#6b7280; margin:0;">
        {{ $documents->count() }} {{ $documents->count() === 1 ? 'file' : 'files' }}
      </p>
      @if(!$showUploadForm)
      <button wire:click="openUploadForm"
        class="w-full! md:w-auto! min-h-[44px] md:min-h-0"
        style="font-size:13px; font-weight:500; color:#ffffff;
               background:#185FA5; border:none; border-radius:8px;
               padding:8px 16px; cursor:pointer;">
        + Upload Document
      </button>
      @endif
    </div>

    @if($showUploadForm)
    <div class="p-4! md:p-6!" style="padding:20px 24px; border-bottom:1px solid #f3f4f6;
                background:#f9fafb;">
      <p style="font-size:13px; font-weight:500; color:#111827; margin-bottom:16px;">
        Upload New Document
      </p>
      <div class="grid! grid-cols-1! md:grid-cols-2!" style="display:grid; grid-template-columns:1fr 1fr; gap:16px; margin-bottom:16px;">
        <div>
          <div x-data="{ progress: 0, uploading: false }"
               x-on:livewire-upload-start="uploading = true; progress = 0"
               x-on:livewire-upload-finish="uploading = false; progress = 100"
               x-on:livewire-upload-error="uploading = false; progress = 0"
               x-on:livewire-upload-progress="progress = $event.detail.progress">

            <label style="display:block; font-size:13px; font-weight:500;
                          color:#374151; margin-bottom:6px;">
              File <span style="color:#dc2626;">*</span>
            </label>

            <input type="file"
                   wire:model="uploadFile"
                   accept=".pdf,.jpg,.jpeg,.png"
                   style="width:100%; border:1px solid #e5e7eb; border-radius:8px;
                          padding:8px 12px; font-size:13px; background:#ffffff;
                          box-sizing:border-box;">

            @error('uploadFile')
              <p style="font-size:11px; color:#dc2626; margin-top:3px;">{{ $message }}</p>
            @enderror

            <p style="font-size:11px; color:#9ca3af; margin-top:4px;">
              PDF, JPG, PNG — max 10MB
            </p>

            <div x-show="uploading" style="margin-top:8px;">
              <div style="display:flex; justify-content:space-between;
                          align-items:center; margin-bottom:4px;">
                <p style="font-size:12px; color:#185FA5; margin:0;">Uploading...</p>
                <p style="font-size:12px; color:#185FA5; margin:0;"
                   x-text="progress + '%'"></p>
              </div>
              <div style="width:100%; background:#e5e7eb; border-radius:999px; height:6px;">
                <div style="background:#185FA5; border-radius:999px; height:6px;
                            transition: width 0.3s ease;"
                     :style="'width:' + progress + '%'">
                </div>
              </div>
            </div>

            <div x-show="!uploading && progress === 100"
                 style="margin-top:6px; font-size:12px; color:#16a34a;">
              ✓ File ready to upload
            </div>

          </div>
        </div>
        <div>
          <label style="display:block; font-size:13px; font-weight:500;
                        color:#374151; margin-bottom:6px;">
            Category
          </label>
          <select wire:model="uploadCategory"
            style="width:100%; border:1px solid #e5e7eb; border-radius:8px;
                   padding:9px 12px; font-size:13px; background:#ffffff;
                   outline:none; box-sizing:border-box;">
            <option value="">— Select category —</option>
            <option value="MRI">MRI</option>
            <option value="X-Ray">X-Ray</option>
            <option value="Scan">Scan</option>
            <option value="Referral Letter">Referral Letter</option>
            <option value="Insurance">Insurance</option>
            <option value="Lab Results">Lab Results</option>
            <option value="Report">Report</option>
            <option value="Other">Other</option>
          </select>
        </div>
      </div>


      <div class="flex! flex-col-reverse md:flex-row md:justify-end! gap-2 md:gap-2.5" style="display:flex; justify-content:flex-end; gap:10px;">
        <button type="button" wire:click="cancelUpload"
          class="w-full! md:w-auto! min-h-[44px] md:min-h-0"
          style="font-size:13px; color:#6b7280; background:none;
                 border:none; cursor:pointer; padding:6px 12px;">
          Cancel
        </button>
        <button type="button" wire:click="uploadDocument"
                wire:loading.attr="disabled"
                wire:target="uploadFile, uploadDocument"
          class="w-full! md:w-auto! min-h-[44px] md:min-h-0"
          style="font-size:13px; font-weight:500; color:#ffffff;
                 background:#185FA5; border:none; border-radius:8px;
                 padding:8px 20px; cursor:pointer;">
          <span wire:loading.remove wire:target="uploadFile, uploadDocument">Upload</span>
          <span wire:loading wire:target="uploadFile, uploadDocument">Uploading...</span>
        </button>
      </div>
    </div>
    @endif

    @if($documents->count() > 0)
    <table class="hidden md:table" style="width:100%; border-collapse:collapse;">
      <thead>
        <tr style="background:#f9fafb; border-bottom:1px solid #f3f4f6;">
          <th style="font-size:11px; color:#9ca3af; text-transform:uppercase;
                     letter-spacing:0.05em; padding:10px 24px; text-align:left;">
            File name
          </th>
          <th style="font-size:11px; color:#9ca3af; text-transform:uppercase;
                     letter-spacing:0.05em; padding:10px 12px; text-align:left;">
            Category
          </th>
          <th style="font-size:11px; color:#9ca3af; text-transform:uppercase;
                     letter-spacing:0.05em; padding:10px 12px; text-align:left;">
            Type
          </th>
          <th class="hidden xl:table-cell" style="font-size:11px; color:#9ca3af; text-transform:uppercase;
                     letter-spacing:0.05em; padding:10px 12px; text-align:left;">
            Size
          </th>
          <th style="font-size:11px; color:#9ca3af; text-transform:uppercase;
                     letter-spacing:0.05em; padding:10px 12px; text-align:left;">
            Date
          </th>
          <th style="width:120px;"></th>
        </tr>
      </thead>
      <tbody>
        @foreach($documents as $document)
          @if($deletingDocumentId === $document->id)
          <tr style="background:#fef2f2; border-bottom:1px solid #f3f4f6;">
            <td colspan="5" style="padding:12px 24px;">
              <p style="font-size:13px; color:#dc2626; margin:0;">
                Delete <strong>{{ $document->file_name }}</strong>?
                This cannot be undone.
              </p>
            </td>
            <td style="padding:12px 24px;">
              <div style="display:flex; gap:6px;">
                <button wire:click="deleteDocument"
                  style="font-size:11px; color:#ffffff; background:#dc2626;
                         border:none; border-radius:6px;
                         padding:4px 10px; cursor:pointer;">
                  Delete
                </button>
                <button wire:click="cancelDelete"
                  style="font-size:11px; color:#6b7280; background:none;
                         border:none; cursor:pointer;">
                  Cancel
                </button>
              </div>
            </td>
          </tr>
          @elseif($editingDocumentId === $document->id)
          <tr style="border-bottom:1px solid #f9fafb; background:#f9fafb;">
            <td style="padding:14px 24px;">
              <div style="display:flex; align-items:center; gap:4px;">
                <input type="text"
                       wire:model="editFileName"
                       maxlength="200"
                       autofocus
                       style="width:180px; border:1px solid #e5e7eb; border-radius:6px;
                              padding:6px 10px; font-size:13px; background:#ffffff;
                              outline:none; box-sizing:border-box;">
                <span style="font-size:13px; color:#9ca3af; user-select:none;">
                  {{ $editFileExtension }}
                </span>
              </div>
              @error('editFileName')
                <p style="font-size:11px; color:#dc2626; margin:4px 0 0;">{{ $message }}</p>
              @enderror
            </td>
            <td style="padding:14px 12px;">
              <select wire:model="editCategory"
                style="width:140px; border:1px solid #e5e7eb; border-radius:6px;
                       padding:6px 10px; font-size:13px; background:#ffffff;
                       outline:none; box-sizing:border-box;">
                <option value="">— No category —</option>
                <option value="MRI">MRI</option>
                <option value="X-Ray">X-Ray</option>
                <option value="Scan">Scan</option>
                <option value="Referral Letter">Referral Letter</option>
                <option value="Insurance">Insurance</option>
                <option value="Lab Results">Lab Results</option>
                <option value="Report">Report</option>
                <option value="Other">Other</option>
              </select>
              @error('editCategory')
                <p style="font-size:11px; color:#dc2626; margin:4px 0 0;">{{ $message }}</p>
              @enderror
            </td>
            <td style="padding:14px 12px; font-size:13px; color:#374151; text-transform:uppercase;">
              {{ $document->file_type ?? '—' }}
            </td>
            <td class="hidden xl:table-cell" style="padding:14px 12px; font-size:13px; color:#374151;">
              {{ $document->displayFileSize() }}
            </td>
            <td style="padding:14px 12px; font-size:13px; color:#6b7280;">
              {{ $document->created_at->format('M d, Y') }}
            </td>
            <td style="padding:14px 24px;">
              <div style="display:flex; gap:8px; align-items:center;">
                <button type="button"
                        x-bind:disabled="saveDocumentEditSubmitting"
                        x-on:click="runWire('saveDocumentEditSubmitting', () => $wire.saveDocumentEdit())"
                  style="font-size:11px; border:1px solid #B5D4F4; border-radius:6px;
                         padding:4px 10px; background:#185FA5; color:#ffffff;
                         cursor:pointer;">
                  <x-loading.busy-button alpine-busy="saveDocumentEditSubmitting" idle-label="Save" busy-label="Saving…" />
                </button>
                <button type="button" wire:click="cancelEditDocument"
                  style="font-size:11px; color:#6b7280; background:none;
                         border:none; cursor:pointer;">
                  Cancel
                </button>
              </div>
            </td>
          </tr>
          @else
          <tr style="border-bottom:1px solid #f9fafb;"
              onmouseover="this.style.background='#f9fafb'"
              onmouseout="this.style.background='transparent'">
            <td style="padding:14px 24px;">
              <div style="display:flex; align-items:center; gap:10px;">
                @if(in_array(strtolower($document->file_type), ['jpg','jpeg','png']))
                  <span style="font-size:18px;">🖼️</span>
                @else
                  <span style="font-size:18px;">📄</span>
                @endif
                <p style="font-size:13px; font-weight:500; color:#111827; margin:0;">
                  {{ $document->file_name ?? 'Unknown' }}
                </p>
              </div>
            </td>
            <td style="padding:14px 12px;">
              @if($document->category)
                <span style="font-size:11px; font-weight:500; padding:3px 10px;
                             border-radius:20px; background:#f3f4f6; color:#374151;">
                  {{ $document->category }}
                </span>
              @else
                <span style="color:#d1d5db;">—</span>
              @endif
            </td>
            <td style="padding:14px 12px; font-size:13px; color:#374151; text-transform:uppercase;">
              {{ $document->file_type ?? '—' }}
            </td>
            <td class="hidden xl:table-cell" style="padding:14px 12px; font-size:13px; color:#374151;">
              {{ $document->displayFileSize() }}
            </td>
            <td style="padding:14px 12px; font-size:13px; color:#6b7280;">
              {{ $document->created_at->format('M d, Y') }}
            </td>
            <td style="padding:14px 24px;">
              <div style="display:flex; gap:8px; align-items:center;">
                <button type="button" wire:click="downloadDocument({{ $document->id }})"
                  style="font-size:11px; border:1px solid #B5D4F4; border-radius:6px;
                         padding:4px 10px; background:#ffffff; color:#185FA5;
                         cursor:pointer;">
                  Download
                </button>
                <button type="button" wire:click="startEditDocument({{ $document->id }})"
                  style="font-size:11px; color:#6b7280; background:none;
                         border:none; cursor:pointer;">
                  Edit
                </button>
                <button type="button" wire:click="confirmDelete({{ $document->id }})"
                  style="font-size:11px; color:#dc2626; background:none;
                         border:none; cursor:pointer;">
                  Delete
                </button>
              </div>
            </td>
          </tr>
          @endif
        @endforeach
      </tbody>
    </table>

    {{-- Mobile card list — replaces document table below md. --}}
    <div class="block md:hidden divide-y divide-gray-100">
      @foreach($documents as $document)
        @if($deletingDocumentId === $document->id)
          <div class="p-4 bg-red-50 flex flex-col gap-3">
            <p class="text-sm text-red-600">Delete <strong>{{ $document->file_name }}</strong>? This cannot be undone.</p>
            <div class="flex gap-2">
              <button wire:click="deleteDocument" class="flex-1 min-h-[44px] text-sm text-white rounded-lg" style="background:#dc2626;">Delete</button>
              <button wire:click="cancelDelete" class="flex-1 min-h-[44px] text-sm text-gray-600 rounded-lg border border-gray-200 bg-white">Cancel</button>
            </div>
          </div>
        @elseif($editingDocumentId === $document->id)
          <div class="p-4 bg-gray-50 flex flex-col gap-3">
            <div class="flex items-center gap-1">
              <input type="text" wire:model="editFileName" maxlength="200" autofocus
                class="flex-1 min-w-0" style="border:1px solid #e5e7eb; border-radius:6px; padding:6px 10px; font-size:13px; background:#ffffff; outline:none;">
              <span class="text-sm text-gray-400 select-none">{{ $editFileExtension }}</span>
            </div>
            @error('editFileName')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
            <select wire:model="editCategory" style="border:1px solid #e5e7eb; border-radius:6px; padding:6px 10px; font-size:13px; background:#ffffff; outline:none;">
              <option value="">— No category —</option>
              <option value="MRI">MRI</option>
              <option value="X-Ray">X-Ray</option>
              <option value="Scan">Scan</option>
              <option value="Referral Letter">Referral Letter</option>
              <option value="Insurance">Insurance</option>
              <option value="Lab Results">Lab Results</option>
              <option value="Report">Report</option>
              <option value="Other">Other</option>
            </select>
            <div class="flex gap-2">
              <button type="button"
                      x-bind:disabled="saveDocumentEditSubmitting"
                      x-on:click="runWire('saveDocumentEditSubmitting', () => $wire.saveDocumentEdit())"
                class="flex-1 min-h-[44px] text-sm text-white rounded-lg" style="background:#185FA5;">
                <x-loading.busy-button alpine-busy="saveDocumentEditSubmitting" idle-label="Save" busy-label="Saving…" />
              </button>
              <button type="button" wire:click="cancelEditDocument"
                class="flex-1 min-h-[44px] text-sm text-gray-600 rounded-lg border border-gray-200 bg-white">Cancel</button>
            </div>
          </div>
        @else
          <div class="p-4 flex flex-col gap-2">
            <div class="flex items-center gap-2">
              @if(in_array(strtolower($document->file_type), ['jpg','jpeg','png']))
                <span class="text-lg">🖼️</span>
              @else
                <span class="text-lg">📄</span>
              @endif
              <p class="flex-1 min-w-0 text-sm font-medium text-gray-900 truncate">{{ $document->file_name ?? 'Unknown' }}</p>
            </div>
            <div class="flex items-center gap-2 flex-wrap">
              @if($document->category)
                <span class="text-[11px] font-medium px-2.5 py-0.5 rounded-full bg-gray-100 text-gray-700">{{ $document->category }}</span>
              @endif
              @if($document->file_type)
                <span class="text-xs text-gray-500 uppercase">{{ $document->file_type }}</span>
              @endif
              <span class="text-xs text-gray-500 ml-auto">{{ $document->created_at->format('M d, Y') }}</span>
            </div>
            <div class="flex flex-col gap-2">
              <button type="button" wire:click="downloadDocument({{ $document->id }})"
                class="w-full min-h-[44px] text-sm rounded-lg border bg-white" style="color:#185FA5; border-color:#B5D4F4;">
                Download
              </button>
              <div class="flex gap-2">
                <button type="button" wire:click="startEditDocument({{ $document->id }})"
                  class="flex-1 min-h-[44px] text-sm text-gray-600 rounded-lg border border-gray-200 bg-white">Edit</button>
                <button type="button" wire:click="confirmDelete({{ $document->id }})"
                  class="flex-1 min-h-[44px] text-sm text-red-600 rounded-lg border border-red-200 bg-white">Delete</button>
              </div>
            </div>
          </div>
        @endif
      @endforeach
    </div>
    @else
      @if(!$showUploadForm)
      <div style="padding:48px 24px; text-align:center;">
        <p style="font-size:14px; font-weight:500; color:#6b7280; margin-bottom:4px;">
          No documents uploaded yet.
        </p>
        <p style="font-size:12px; color:#9ca3af;">
          Click + Upload Document to add the first file.
        </p>
      </div>
      @endif
    @endif

  </div>
</div>
</x-filament::page>
