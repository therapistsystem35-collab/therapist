@php
    use App\Domains\Templates\Enums\TemplateFieldType;
    use App\Domains\Templates\Services\FormEntryService;
@endphp
<x-filament::page>
@include('filament.physio.patients._responsive-utils')
<div class="p-4! md:px-8! md:py-4!" style="background:#f9fafb; min-height:100vh;"
     x-data="{
         saveTemplateSubmitting: false,
         deleteTemplateSubmitting: false,
         runWire(flag, callback) {
             return window.tlRunWire(this, flag, callback);
         },
     }">

    <p class="text-xl! md:text-2xl!" style="font-size:22px; font-weight:500; color:#111827; margin:0 0 4px;">My Assessment Templates</p>
    <p style="font-size:13px; color:#6b7280; margin:0 0 20px;">
        Create and manage custom assessment forms for patient, case, and session levels.
    </p>

    <div style="display:flex; justify-content:flex-end; margin-bottom:16px;">
        <button type="button" wire:click="openCreateModal"
            class="w-full! md:w-auto! min-h-[44px] md:min-h-0"
            style="font-size:13px; font-weight:500; color:#ffffff; background:#185FA5; border:none; border-radius:8px; padding:9px 20px; cursor:pointer;">
            + Create Template
        </button>
    </div>

    <div style="background:#ffffff; border:1px solid #e5e7eb; border-radius:12px; overflow:hidden;">
        @if ($myTemplates->count() > 0)
            <div class="overflow-x-auto">
            <table style="width:100%; border-collapse:collapse; min-width:640px;">
                <thead>
                    <tr style="background:#f9fafb; border-bottom:1px solid #f3f4f6;">
                        <th style="font-size:11px; color:#9ca3af; text-transform:uppercase; letter-spacing:0.05em; padding:12px 24px; text-align:left;">Name</th>
                        <th style="font-size:11px; color:#9ca3af; text-transform:uppercase; letter-spacing:0.05em; padding:12px 12px; text-align:left;">Level</th>
                        <th style="font-size:11px; color:#9ca3af; text-transform:uppercase; letter-spacing:0.05em; padding:12px 12px; text-align:left;">Fields</th>
                        <th style="font-size:11px; color:#9ca3af; text-transform:uppercase; letter-spacing:0.05em; padding:12px 12px; text-align:left;">Created</th>
                        <th style="font-size:11px; color:#9ca3af; text-transform:uppercase; letter-spacing:0.05em; padding:12px 24px; text-align:right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($myTemplates as $template)
                        <tr style="border-bottom:1px solid #f9fafb;">
                            <td style="padding:14px 24px;">
                                <p style="font-size:13px; font-weight:500; color:#111827; margin:0;">{{ $template->name }}</p>
                                @if ($template->desc)
                                    <p style="font-size:11px; color:#9ca3af; margin:4px 0 0;">{{ $template->desc }}</p>
                                @endif
                            </td>
                            <td style="padding:14px 12px;">
                                <span style="font-size:12px; font-weight:500; padding:3px 10px; border-radius:20px; background:#E6F1FB; color:#185FA5; text-transform:capitalize;">
                                    {{ $template->level }}
                                </span>
                            </td>
                            <td style="padding:14px 12px; font-size:13px; color:#374151;">
                                {{ $template->fields_count ?? $template->fields->count() }}
                            </td>
                            <td style="padding:14px 12px; font-size:13px; color:#6b7280;">
                                {{ $template->created_at?->format('M d, Y') ?? '—' }}
                            </td>
                            <td style="padding:14px 24px; text-align:right; white-space:nowrap;">
                                @if ($deletingTemplateId === $template->id)
                                    <span style="font-size:12px; color:#6b7280; margin-right:8px;">Delete?</span>
                                    <button type="button"
                                            x-bind:disabled="deleteTemplateSubmitting"
                                            x-on:click="runWire('deleteTemplateSubmitting', () => $wire.deleteTemplate())"
                                        style="font-size:11px; color:#ffffff; background:#dc2626; border:none; border-radius:6px; padding:4px 10px; cursor:pointer; margin-right:4px;">
                                        <x-loading.busy-button alpine-busy="deleteTemplateSubmitting" idle-label="Yes" busy-label="Deleting…" />
                                    </button>
                                    <button type="button" wire:click="cancelDelete"
                                        style="font-size:11px; color:#6b7280; background:none; border:1px solid #e5e7eb; border-radius:6px; padding:4px 10px; cursor:pointer;">
                                        No
                                    </button>
                                @else
                                    <button type="button" wire:click="viewFields({{ $template->id }})"
                                        style="font-size:11px; color:#185FA5; background:none; border:1px solid #B5D4F4; border-radius:6px; padding:4px 10px; cursor:pointer; margin-right:6px;">
                                        View Fields
                                    </button>
                                    <button type="button" wire:click="confirmDeleteTemplate({{ $template->id }})"
                                        style="font-size:11px; color:#dc2626; background:none; border:1px solid #fecaca; border-radius:6px; padding:4px 10px; cursor:pointer;">
                                        Delete
                                    </button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>
        @else
            <div style="padding:48px 24px; text-align:center;">
                <p style="font-size:14px; color:#9ca3af; font-style:italic; margin:0 0 16px;">
                    No custom templates yet. Create your first assessment template.
                </p>
                <button type="button" wire:click="openCreateModal"
                    style="font-size:13px; font-weight:500; color:#185FA5; background:none; border:1px solid #B5D4F4; border-radius:8px; padding:8px 16px; cursor:pointer;">
                    + Create Template
                </button>
            </div>
        @endif
    </div>

    {{-- Create Template Modal --}}
    {{-- Teleported to body so the backdrop fixes to the viewport, --}}
    {{-- escaping any Filament parent transforms/overflow. --}}
    @if ($showCreateModal)
    <template x-teleport="body">
    <div style="position: fixed; inset: 0; z-index: 9999; display: flex; align-items: center; justify-content: center; background: rgba(0, 0, 0, 0.45);"
         wire:click.self="closeCreateModal">
        <div class="mx-4 md:mx-0 p-5! md:p-8!" style="position: relative; z-index: 10000; background:#ffffff; width:100%; max-width:640px; border-radius:16px; padding:32px; max-height:90vh; overflow-y:auto; box-shadow:0 20px 60px rgba(0,0,0,0.12);">

            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:24px;">
                <p style="font-size:18px; font-weight:500; color:#111827; margin:0;">Create Template</p>
                <button type="button" wire:click="closeCreateModal"
                    style="font-size:18px; color:#9ca3af; background:none; border:none; cursor:pointer;">✕</button>
            </div>

            <div style="margin-bottom:16px;">
                <label style="display:block; font-size:13px; font-weight:500; color:#374151; margin-bottom:6px;">
                    Template name <span style="color:#dc2626;">*</span>
                </label>
                <input type="text" wire:model="newTemplate_name"
                    style="width:100%; border:1px solid #e5e7eb; border-radius:8px; padding:8px 12px; font-size:13px; outline:none; box-sizing:border-box;">
                @error('newTemplate_name')
                    <p style="font-size:11px; color:#dc2626; margin-top:4px;">{{ $message }}</p>
                @enderror
            </div>

            <div style="margin-bottom:16px;">
                <label style="display:block; font-size:13px; font-weight:500; color:#374151; margin-bottom:6px;">
                    Level <span style="color:#dc2626;">*</span>
                </label>
                <select wire:model="newTemplate_level"
                    style="width:100%; border:1px solid #e5e7eb; border-radius:8px; padding:8px 12px; font-size:13px; outline:none; background:#ffffff; box-sizing:border-box;">
                    <option value="patient">Patient</option>
                    <option value="case">Case</option>
                    <option value="session">Session</option>
                </select>
                @error('newTemplate_level')
                    <p style="font-size:11px; color:#dc2626; margin-top:4px;">{{ $message }}</p>
                @enderror
            </div>

            <div style="margin-bottom:20px;">
                <label style="display:block; font-size:13px; font-weight:500; color:#374151; margin-bottom:6px;">Description</label>
                <textarea wire:model="newTemplate_desc" rows="2"
                    style="width:100%; border:1px solid #e5e7eb; border-radius:8px; padding:8px 12px; font-size:13px; outline:none; resize:vertical; box-sizing:border-box;"></textarea>
            </div>

            <p style="font-size:11px; font-weight:500; color:#9ca3af; text-transform:uppercase; letter-spacing:0.07em; margin-bottom:12px;">
                Fields
            </p>

            @foreach ($newTemplate_fields as $index => $field)
                <div style="border:1px solid #e5e7eb; border-radius:10px; padding:16px; margin-bottom:12px; background:#fafafa;">
                    <div class="grid! grid-cols-1! sm:grid-cols-[1fr_140px_80px_32px]!" style="display:grid; grid-template-columns:1fr 140px 80px 32px; gap:10px; align-items:end; margin-bottom:10px;">
                        <div>
                            <label style="display:block; font-size:11px; color:#6b7280; margin-bottom:4px;">Label</label>
                            <input type="text" wire:model="newTemplate_fields.{{ $index }}.label"
                                style="width:100%; border:1px solid #e5e7eb; border-radius:6px; padding:6px 10px; font-size:13px; box-sizing:border-box;">
                            @error('newTemplate_fields.'.$index.'.label')
                                <p style="font-size:11px; color:#dc2626; margin-top:2px;">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label style="display:block; font-size:11px; color:#6b7280; margin-bottom:4px;">Type</label>
                            <select wire:model.live="newTemplate_fields.{{ $index }}.type"
                                style="width:100%; border:1px solid #e5e7eb; border-radius:6px; padding:6px 8px; font-size:12px; box-sizing:border-box;">
                                @foreach (TemplateFieldType::cases() as $fieldType)
                                    <option value="{{ $fieldType->value }}">{{ $fieldType->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div style="padding-bottom:6px;">
                            @if (($field['type'] ?? '') !== 'section')
                                <label style="display:flex; align-items:center; gap:6px; font-size:12px; color:#374151; cursor:pointer;">
                                    <input type="checkbox" wire:model="newTemplate_fields.{{ $index }}.required">
                                    Required
                                </label>
                            @endif
                        </div>
                        <button type="button" wire:click="removeField({{ $index }})"
                            @if(count($newTemplate_fields) <= 1) disabled @endif
                            style="font-size:16px; color:#9ca3af; background:none; border:none; cursor:pointer; padding:4px;"
                            title="Remove field">✕</button>
                    </div>

                    @if (in_array($field['type'] ?? '', TemplateFieldType::optionBearingValues(), true))
                        <div style="margin-top:8px; padding-top:10px; border-top:1px solid #e5e7eb;">
                            <p style="font-size:11px; color:#6b7280; margin:0 0 8px;">Options</p>
                            @foreach ($field['options'] ?? [] as $optionIndex => $option)
                                <div style="display:flex; gap:8px; margin-bottom:6px;">
                                    <input type="text" wire:model="newTemplate_fields.{{ $index }}.options.{{ $optionIndex }}"
                                        placeholder="Option value"
                                        style="flex:1; border:1px solid #e5e7eb; border-radius:6px; padding:6px 10px; font-size:12px; box-sizing:border-box;">
                                    <button type="button" wire:click="removeFieldOption({{ $index }}, {{ $optionIndex }})"
                                        style="font-size:12px; color:#dc2626; background:none; border:1px solid #fecaca; border-radius:6px; padding:4px 8px; cursor:pointer;">
                                        Remove
                                    </button>
                                </div>
                            @endforeach
                            <button type="button" wire:click="addFieldOption({{ $index }})"
                                style="font-size:11px; color:#185FA5; background:none; border:1px solid #B5D4F4; border-radius:6px; padding:4px 10px; cursor:pointer;">
                                + Add option
                            </button>
                            @error('newTemplate_fields.'.$index.'.options')
                                <p style="font-size:11px; color:#dc2626; margin-top:4px;">{{ $message }}</p>
                            @enderror
                        </div>
                    @endif

                    @if (TemplateFieldType::tryFrom($field['type'] ?? '')?->bearsScaleConfig())
                        <div style="margin-top:8px; padding-top:10px; border-top:1px solid #e5e7eb; display:grid; grid-template-columns:repeat(3, 1fr); gap:10px;">
                            <div>
                                <label style="display:block; font-size:11px; color:#6b7280; margin-bottom:4px;">Min</label>
                                <input type="number" wire:model="newTemplate_fields.{{ $index }}.scale_min"
                                    style="width:100%; border:1px solid #e5e7eb; border-radius:6px; padding:6px 10px; font-size:12px; box-sizing:border-box;">
                            </div>
                            <div>
                                <label style="display:block; font-size:11px; color:#6b7280; margin-bottom:4px;">Max</label>
                                <input type="number" wire:model="newTemplate_fields.{{ $index }}.scale_max"
                                    style="width:100%; border:1px solid #e5e7eb; border-radius:6px; padding:6px 10px; font-size:12px; box-sizing:border-box;">
                            </div>
                            <div>
                                <label style="display:block; font-size:11px; color:#6b7280; margin-bottom:4px;">Step</label>
                                <input type="number" min="1" wire:model="newTemplate_fields.{{ $index }}.scale_step"
                                    style="width:100%; border:1px solid #e5e7eb; border-radius:6px; padding:6px 10px; font-size:12px; box-sizing:border-box;">
                            </div>
                            @error('newTemplate_fields.'.$index.'.scale_max')
                                <p style="font-size:11px; color:#dc2626; margin-top:4px; grid-column:1 / -1;">{{ $message }}</p>
                            @enderror
                            @error('newTemplate_fields.'.$index.'.scale_step')
                                <p style="font-size:11px; color:#dc2626; margin-top:4px; grid-column:1 / -1;">{{ $message }}</p>
                            @enderror
                        </div>
                    @endif
                </div>
            @endforeach

            @error('newTemplate_fields')
                <p style="font-size:11px; color:#dc2626; margin-bottom:12px;">{{ $message }}</p>
            @enderror

            <button type="button" wire:click="addField"
                style="font-size:12px; color:#185FA5; background:none; border:1px dashed #B5D4F4; border-radius:8px; padding:8px 16px; cursor:pointer; width:100%; margin-bottom:20px;">
                + Add Field
            </button>

            <div class="flex! flex-col-reverse md:flex-row md:justify-end! gap-2 md:gap-2.5" style="display:flex; justify-content:flex-end; gap:10px; padding-top:16px; border-top:1px solid #f3f4f6;">
                <button type="button" wire:click="closeCreateModal"
                    class="w-full! md:w-auto! min-h-[44px] md:min-h-0"
                    style="font-size:13px; color:#6b7280; background:none; border:none; cursor:pointer; padding:8px 16px;">
                    Cancel
                </button>
                <button type="button"
                        x-bind:disabled="saveTemplateSubmitting"
                        x-on:click="runWire('saveTemplateSubmitting', () => $wire.saveTemplate())"
                    class="w-full! md:w-auto! min-h-[44px] md:min-h-0"
                    style="font-size:13px; font-weight:500; color:#ffffff; background:#185FA5; border:none; border-radius:8px; padding:9px 24px; cursor:pointer;">
                    <x-loading.busy-button alpine-busy="saveTemplateSubmitting" idle-label="Save Template" busy-label="Saving…" />
                </button>
            </div>
        </div>
    </div>
    </template>
    @endif

    {{-- View Fields Modal --}}
    {{-- Teleported to body so the backdrop fixes to the viewport. --}}
    @if ($showViewFieldsModal && $viewingTemplate)
    <template x-teleport="body">
    <div style="position: fixed; inset: 0; z-index: 9999; display: flex; align-items: center; justify-content: center; background: rgba(0, 0, 0, 0.45);"
         wire:click.self="closeViewFields">
        <div class="mx-4 md:mx-0 p-5! md:p-8!" style="position: relative; z-index: 10000; background:#ffffff; width:100%; max-width:520px; border-radius:16px; padding:32px; max-height:80vh; overflow-y:auto; box-shadow:0 20px 60px rgba(0,0,0,0.12);">

            <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:20px;">
                <div>
                    <p style="font-size:10px; font-weight:500; color:#185FA5; text-transform:uppercase; letter-spacing:0.07em; margin-bottom:4px;">
                        {{ ucfirst($viewingTemplate->level) }} level
                    </p>
                    <p style="font-size:18px; font-weight:500; color:#111827; margin:0;">{{ $viewingTemplate->name }}</p>
                    @if ($viewingTemplate->desc)
                        <p style="font-size:12px; color:#9ca3af; margin-top:4px;">{{ $viewingTemplate->desc }}</p>
                    @endif
                </div>
                <button type="button" wire:click="closeViewFields"
                    style="font-size:18px; color:#9ca3af; background:none; border:none; cursor:pointer;">✕</button>
            </div>

            @forelse ($viewingTemplate->fields as $field)
                <div style="padding:12px 0; border-bottom:1px solid #f3f4f6;">
                    <p style="font-size:13px; font-weight:500; color:#111827; margin:0 0 4px;">
                        {{ $field->label }}
                        @if ($field->required)
                            <span style="color:#dc2626;">*</span>
                        @endif
                    </p>
                    <p style="font-size:12px; color:#6b7280; margin:0; text-transform:capitalize;">
                        Type: {{ TemplateFieldType::tryFrom($field->type)?->label() ?? $field->type }}
                    </p>
                    @if (in_array($field->type, TemplateFieldType::optionBearingValues(), true) && ! empty($field->option_json))
                        <p style="font-size:11px; color:#9ca3af; margin:6px 0 0;">
                            Options: {{ implode(', ', app(FormEntryService::class)->normalizeSelectOptions($field)) }}
                        </p>
                    @endif
                    @if ($field->type === 'scale' && is_array($field->option_json))
                        <p style="font-size:11px; color:#9ca3af; margin:6px 0 0;">
                            Scale: {{ $field->option_json['min'] ?? 0 }}–{{ $field->option_json['max'] ?? 10 }}
                            (step {{ $field->option_json['step'] ?? 1 }})
                        </p>
                    @endif
                </div>
            @empty
                <p style="font-size:13px; color:#9ca3af; font-style:italic;">No fields defined.</p>
            @endforelse

            <div style="display:flex; justify-content:flex-end; margin-top:16px;">
                <button type="button" wire:click="closeViewFields"
                    style="font-size:13px; color:#6b7280; background:none; border:none; cursor:pointer; padding:8px 16px;">
                    Close
                </button>
            </div>
        </div>
    </div>
    </template>
    @endif

</div>
</x-filament::page>
