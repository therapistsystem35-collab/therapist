<?php

declare(strict_types=1);

namespace App\Core\Export;

use ArPHP\I18N\Arabic;

/**
 * dompdf draws glyphs in raw string order and has no bidi/shaping engine —
 * it does not join Arabic letters into their contextual forms and does not
 * reorder right-to-left runs. This mirrors the classic arabic_reshaper +
 * python-bidi combo for renderers without a real text-shaping engine: shape
 * each Arabic letter into its correct presentation form and reorder RTL runs
 * into the visual order dompdf needs, using ar-php's glyph-joining routine
 * (the standard PHP equivalent, historically used the same way for TCPDF).
 */
final class ArabicTextShaper
{
    private const ARABIC_PATTERN = '/\p{Arabic}/u';

    /** ar-php's own wrap limit when no narrower one is asked for. */
    private const DEFAULT_MAX_CHARS = 200;

    /** Reused across calls — construction just loads static character tables. */
    private static ?Arabic $shaper = null;

    public static function containsArabic(?string $text): bool
    {
        return $text !== null && $text !== '' && preg_match(self::ARABIC_PATTERN, $text) === 1;
    }

    /**
     * Shape + visually reorder Arabic text for dompdf. Returns plain UTF-8
     * (HTML entities decoded), safe to pass through Blade's normal `{{ }}`
     * escaping — any literal `< > & "` the user typed survives untouched
     * and gets escaped normally by the caller.
     *
     * Non-Arabic text is returned unchanged.
     *
     * dompdf wraps a long line after it has been reordered, which puts the end
     * of a sentence on its first line. Pass $maxCharsPerLine (about what the
     * column holds) to have each wrapped line shaped and reordered on its own,
     * joined with line breaks, so the sentence starts on the first line. Null
     * keeps the long-standing behavior.
     */
    public static function shape(?string $text, ?int $maxCharsPerLine = null): string
    {
        if (! self::containsArabic($text)) {
            return (string) $text;
        }

        $shaped = self::instance()->utf8Glyphs($text, self::wrapLimit($text, $maxCharsPerLine), false, true);

        return html_entity_decode($shaped, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * Renders a safe, self-contained `<span>` for direct Blade output: shapes
     * the text, escapes it, and applies the `.arabic-text` class only when
     * Arabic was actually detected — so mixed-content fields don't get
     * right-aligned/RTL'd when they happen to be plain English.
     */
    public static function render(?string $text, ?int $maxCharsPerLine = null): string
    {
        $shaped = self::shape($text, $maxCharsPerLine);
        $class = self::containsArabic($text) ? ' class="arabic-text"' : '';

        return '<span'.$class.'>'.e($shaped).'</span>';
    }

    /**
     * Render text for LTR clinical fields that may contain an Arabic run inside
     * otherwise English text, such as "Sarah علي Demo". In that mixed case we
     * shape Arabic glyphs without reversing the whole string, then let the LTR
     * context keep the English tokens in their original order.
     */
    public static function renderMixedAware(?string $text): string
    {
        if (! self::containsArabic($text)) {
            return '<span>'.e((string) $text).'</span>';
        }

        $mixed = self::containsStrongLtr($text);
        $shaped = $mixed
            ? html_entity_decode(self::instance()->utf8Glyphs((string) $text, 200, false, false), ENT_QUOTES | ENT_HTML5, 'UTF-8')
            : self::shape($text);
        $class = $mixed ? ' class="arabic-text arabic-text--mixed"' : ' class="arabic-text"';

        return '<span'.$class.'>'.e($shaped).'</span>';
    }

    private static function containsStrongLtr(?string $text): bool
    {
        return $text !== null && $text !== '' && preg_match('/[A-Za-z0-9]/u', $text) === 1;
    }

    /**
     * ar-php wraps at the last space before the limit and loses text when a
     * word is longer than the limit, so such text keeps the default limit.
     */
    private static function wrapLimit(string $text, ?int $maxCharsPerLine): int
    {
        if ($maxCharsPerLine === null || $maxCharsPerLine < 10) {
            return self::DEFAULT_MAX_CHARS;
        }

        foreach (preg_split('/\s+/u', $text) ?: [] as $word) {
            if (mb_strlen($word) >= $maxCharsPerLine) {
                return self::DEFAULT_MAX_CHARS;
            }
        }

        return $maxCharsPerLine;
    }

    private static function instance(): Arabic
    {
        return self::$shaper ??= new Arabic;
    }

    /**
     * `@font-face` rules for the bundled Amiri typeface — dompdf's built-in
     * fonts (DejaVu Sans included) have no Arabic glyph coverage at all.
     * Static, non-user-controlled markup — safe to echo raw via `{!! !!}`.
     */
    public static function fontFaceCss(): string
    {
        $regular = public_path('fonts/amiri/Amiri-Regular.ttf');
        $bold = public_path('fonts/amiri/Amiri-Bold.ttf');

        return <<<CSS
            @font-face {
                font-family: 'Amiri';
                font-style: normal;
                font-weight: normal;
                src: url('file://{$regular}') format('truetype');
            }
            @font-face {
                font-family: 'Amiri';
                font-style: normal;
                font-weight: bold;
                src: url('file://{$bold}') format('truetype');
            }
            CSS;
    }
}
