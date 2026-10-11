{{-- One line per div so breaks survive; each line is shaped on its own. Arabic lines align right. Prop: $text, optional $chars (column width in characters; wraps Arabic per line) --}}
@foreach (preg_split('/\R/u', (string) $text) ?: [] as $line)
    @if (trim($line) === '')
        <div>&nbsp;</div>
    @else
        <div @class(['ep-rtl' => \App\Core\Export\ArabicTextShaper::containsArabic($line)])>@arabicTextWrapped($line, $chars ?? null)</div>
    @endif
@endforeach
