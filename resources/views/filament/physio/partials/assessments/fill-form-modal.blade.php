{{-- Teleported to body so the backdrop fixes to the viewport, --}}
{{-- escaping any Filament parent transforms/overflow. --}}
@if ($showFillFormModal)
<template x-teleport="body">
<div style="position: fixed; inset: 0; z-index: 9999; display: flex; align-items: center; justify-content: center; background: rgba(0, 0, 0, 0.45);"
     wire:click.self="closeFillForm">

    <div class="mx-4 md:mx-0 p-5! md:p-8!" style="position: relative; z-index: 10000; background:#ffffff; width:100%; max-width:560px; border-radius:16px; padding:32px; max-height:90vh; overflow-y:auto; box-shadow:0 20px 60px rgba(0,0,0,0.12);">

        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:24px;">
            <div>
                <p style="font-size:10px; font-weight:500; color:#185FA5; text-transform:uppercase; letter-spacing:0.07em; margin-bottom:4px;">Assessment</p>
                <p style="font-size:18px; font-weight:500; color:#111827; margin:0;">
                    {{ $selectedTemplateName ?? 'Fill Assessment' }}
                </p>
            </div>
            <button type="button" wire:click="closeFillForm"
                style="font-size:18px; color:#9ca3af; background:none; border:none; cursor:pointer;">✕</button>
        </div>

        @foreach ($formFields as $field)
            <div style="margin-bottom:16px;">
                <label style="display:block; font-size:13px; font-weight:500; color:#374151; margin-bottom:6px;">
                    {{ $field['label'] }}
                    @if ($field['required'])
                        <span style="color:#dc2626;">*</span>
                    @endif
                </label>

                @if ($field['type'] === 'text')
                    <input type="text" wire:model="formAnswers.{{ $field['id'] }}"
                        style="width:100%; border:1px solid #e5e7eb; border-radius:8px; padding:8px 12px; font-size:13px; outline:none; box-sizing:border-box;">
                @elseif ($field['type'] === 'number')
                    <input type="number" wire:model="formAnswers.{{ $field['id'] }}"
                        style="width:100%; border:1px solid #e5e7eb; border-radius:8px; padding:8px 12px; font-size:13px; outline:none; box-sizing:border-box;">
                @elseif ($field['type'] === 'textarea')
                    <textarea wire:model="formAnswers.{{ $field['id'] }}" rows="3"
                        style="width:100%; border:1px solid #e5e7eb; border-radius:8px; padding:8px 12px; font-size:13px; outline:none; resize:vertical; box-sizing:border-box;"></textarea>
                @elseif ($field['type'] === 'select')
                    <select wire:model="formAnswers.{{ $field['id'] }}"
                        style="width:100%; border:1px solid #e5e7eb; border-radius:8px; padding:8px 12px; font-size:13px; outline:none; background:#ffffff; box-sizing:border-box;">
                        <option value="">— Select —</option>
                        @foreach ($field['option_json'] ?? [] as $option)
                            <option value="{{ $option }}">{{ $option }}</option>
                        @endforeach
                    </select>
                @elseif ($field['type'] === 'boolean')
                    <div style="display:flex; gap:12px;">
                        <label style="display:flex; align-items:center; gap:6px; font-size:13px; cursor:pointer;">
                            <input type="radio" wire:model="formAnswers.{{ $field['id'] }}" value="yes">
                            Yes
                        </label>
                        <label style="display:flex; align-items:center; gap:6px; font-size:13px; cursor:pointer;">
                            <input type="radio" wire:model="formAnswers.{{ $field['id'] }}" value="no">
                            No
                        </label>
                    </div>
                @elseif ($field['type'] === 'date')
                    <input type="date" wire:model="formAnswers.{{ $field['id'] }}"
                        style="width:100%; border:1px solid #e5e7eb; border-radius:8px; padding:8px 12px; font-size:13px; outline:none; box-sizing:border-box;">
                @endif
            </div>
        @endforeach

        <div class="flex! flex-col-reverse md:flex-row md:justify-end! gap-2 md:gap-2.5" style="display:flex; justify-content:flex-end; gap:10px; padding-top:20px; border-top:1px solid #f3f4f6; margin-top:8px;">
            <button type="button" wire:click="closeFillForm"
                class="w-full! md:w-auto! min-h-[44px] md:min-h-0"
                style="font-size:13px; color:#6b7280; background:none; border:none; cursor:pointer; padding:8px 16px;">
                Cancel
            </button>
            <button type="button" wire:click="submitAssessment"
                class="w-full! md:w-auto! min-h-[44px] md:min-h-0"
                style="font-size:13px; font-weight:500; color:#ffffff; background:#185FA5; border:none; border-radius:8px; padding:9px 24px; cursor:pointer;">
                Save Assessment
            </button>
        </div>

    </div>
</div>
</template>
@endif
