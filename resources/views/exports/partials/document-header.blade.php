{{--
  DomPDF document header: logo + right column slot.
  Usage:
    @component('exports.partials.document-header', ['rightClass' => 'clinic-info'])
      ...right column...
    @endcomponent
--}}
@php
    $rightClass = $rightClass ?? 'clinic-info';
    $logoCellWidth = $logoCellWidth ?? null;
    $logoTdAttrs = $logoCellWidth ? ' style="width: '.e($logoCellWidth).';"' : '';
@endphp
    <div class="header">
        <table class="header-table">
            <tr>
                <td{!! $logoTdAttrs !!}>
                    @include('exports.partials.logo', ['logoDataUri' => $logoDataUri ?? ''])
                </td>
                <td class="{{ $rightClass }}">
                    {{ $slot }}
                </td>
            </tr>
        </table>
    </div>
