{{-- Teleported to body so the backdrop fixes to the viewport, --}}
{{-- escaping any Filament parent transforms/overflow. --}}
@if ($showTemplatePickerModal)
<template x-teleport="body">
<div style="position: fixed; inset: 0; z-index: 9999; display: flex; align-items: center; justify-content: center; background: rgba(0, 0, 0, 0.45);"
     wire:click.self="closeTemplatePicker">

    <div class="mx-4 md:mx-0 p-5! md:p-8!" style="position: relative; z-index: 10000; background:#ffffff; width:100%; max-width:520px; border-radius:16px; padding:32px; max-height:80vh; overflow-y:auto; box-shadow:0 20px 60px rgba(0,0,0,0.12);">

        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:24px;">
            <p style="font-size:18px; font-weight:500; color:#111827; margin:0;">Choose Assessment</p>
            <button type="button" wire:click="closeTemplatePicker"
                style="font-size:18px; color:#9ca3af; background:none; border:none; cursor:pointer;">✕</button>
        </div>

        @if (count($templateTemplates['system']) > 0)
            <p style="font-size:11px; font-weight:500; color:#9ca3af; text-transform:uppercase; letter-spacing:0.07em; margin-bottom:10px;">
                Standard Assessments
            </p>
            <div style="display:flex; flex-direction:column; gap:8px; margin-bottom:20px;">
                @foreach ($templateTemplates['system'] as $template)
                    <div style="display:flex; justify-content:space-between; align-items:center; padding:12px 16px; border:1px solid #e5e7eb; border-radius:10px; cursor:pointer;"
                         onmouseover="this.style.borderColor='#B5D4F4';this.style.background='#f0f9ff'"
                         onmouseout="this.style.borderColor='#e5e7eb';this.style.background='#ffffff'">
                        <div>
                            <p style="font-size:13px; font-weight:500; color:#111827; margin:0;">{{ $template->name }}</p>
                            @if ($template->desc)
                                <p style="font-size:11px; color:#9ca3af; margin-top:2px;">{{ $template->desc }}</p>
                            @endif
                        </div>
                        <button type="button" wire:click="selectTemplate({{ $template->id }})"
                            style="font-size:12px; font-weight:500; color:#ffffff; background:#185FA5; border:none; border-radius:8px; padding:6px 16px; cursor:pointer; white-space:nowrap;">
                            Fill
                        </button>
                    </div>
                @endforeach
            </div>
        @endif

        @if (count($templateTemplates['custom']) > 0)
            <p style="font-size:11px; font-weight:500; color:#9ca3af; text-transform:uppercase; letter-spacing:0.07em; margin-bottom:10px;">
                My Templates
            </p>
            <div style="display:flex; flex-direction:column; gap:8px; margin-bottom:20px;">
                @foreach ($templateTemplates['custom'] as $template)
                    <div style="display:flex; justify-content:space-between; align-items:center; padding:12px 16px; border:1px solid #e5e7eb; border-radius:10px;">
                        <div>
                            <p style="font-size:13px; font-weight:500; color:#111827; margin:0;">{{ $template->name }}</p>
                            @if ($template->desc)
                                <p style="font-size:11px; color:#9ca3af; margin-top:2px;">{{ $template->desc }}</p>
                            @endif
                        </div>
                        <button type="button" wire:click="selectTemplate({{ $template->id }})"
                            style="font-size:12px; font-weight:500; color:#ffffff; background:#185FA5; border:none; border-radius:8px; padding:6px 16px; cursor:pointer; white-space:nowrap;">
                            Fill
                        </button>
                    </div>
                @endforeach
            </div>
        @endif

        @if (count($templateTemplates['system']) === 0 && count($templateTemplates['custom']) === 0)
            <style>
                .cd-no-templates { display:flex; flex-direction:column; align-items:center; text-align:center; padding:24px 16px; gap:10px; }
                .cd-no-templates-icon { width:44px; height:44px; border-radius:10px; background:#f3f4f6; display:flex; align-items:center; justify-content:center; font-size:22px; color:#9ca3af; margin-bottom:4px; }
                .cd-no-templates-title { font-size:14px; font-weight:600; color:#374151; }
                .cd-no-templates-text { font-size:13px; color:#6b7280; line-height:1.6; max-width:320px; }
                .cd-no-templates-text strong { color:#374151; font-weight:500; }
            </style>
            <div class="cd-no-templates">
                <div class="cd-no-templates-icon">
                    <i class="ti ti-template" aria-hidden="true"></i>
                </div>
                <div class="cd-no-templates-title">No templates created yet</div>
                <div class="cd-no-templates-text">
                    Custom assessment forms are created by your admin in the Admin panel.
                    In the meantime, use the <strong>Physical Examination</strong> card above
                    to record your clinical findings.
                </div>
            </div>
        @endif

    </div>
</div>
</template>
@endif
