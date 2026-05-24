@php($viewingEntry = $this->viewingEntry)
{{-- Teleported to body so the backdrop fixes to the viewport, --}}
{{-- escaping any Filament parent transforms/overflow. --}}
@if ($viewingEntry)
<template x-teleport="body">
<div style="position: fixed; inset: 0; z-index: 9999; display: flex; align-items: center; justify-content: center; background: rgba(0, 0, 0, 0.45);"
     wire:click.self="closeViewEntry">

    <div class="mx-4 md:mx-0 p-5! md:p-8!" style="position: relative; z-index: 10000; background:#ffffff; width:100%; max-width:560px; border-radius:16px; padding:32px; max-height:90vh; overflow-y:auto; box-shadow:0 20px 60px rgba(0,0,0,0.12);">

        <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:24px;">
            <div>
                <p style="font-size:10px; font-weight:500; color:#185FA5; text-transform:uppercase; letter-spacing:0.07em; margin-bottom:4px;">Assessment Response</p>
                <p style="font-size:18px; font-weight:500; color:#111827; margin:0;">
                    {{ $viewingEntry->template?->name ?? 'Assessment' }}
                </p>
                <p style="font-size:12px; color:#9ca3af; margin-top:4px;">
                    Filled: {{ $viewingEntry->filled_at?->format('M d, Y') ?? '—' }}
                    · By: {{ $viewingEntry->therapist?->fullName() ?? '—' }}
                </p>
            </div>
            <button type="button" wire:click="closeViewEntry"
                style="font-size:18px; color:#9ca3af; background:none; border:none; cursor:pointer;">✕</button>
        </div>

        @foreach ($viewingEntry->answers as $answer)
            <div style="margin-bottom:16px; padding-bottom:16px; border-bottom:1px solid #f3f4f6;">
                <p style="font-size:11px; color:#9ca3af; text-transform:uppercase; letter-spacing:0.05em; margin-bottom:4px;">
                    {{ $answer->templateField?->label ?? '—' }}
                </p>
                <p style="font-size:13px; font-weight:500; color:#111827; margin:0;">
                    {{ $answer->value ?: '—' }}
                </p>
            </div>
        @endforeach

        <div style="display:flex; justify-content:flex-end; margin-top:8px;">
            <button type="button" wire:click="closeViewEntry"
                style="font-size:13px; color:#6b7280; background:none; border:none; cursor:pointer; padding:8px 16px;">
                Close
            </button>
        </div>

    </div>
</div>
</template>
@endif
