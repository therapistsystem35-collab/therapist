/** Long-form clinical text on the case page: 15px with a 1.6 line height. Short values stay at 14px (`text-sm`). */
export const CASE_READING_TEXT = 'text-[15px] leading-[1.65]';
/** A case field label: 13px, medium, between muted and foreground. */
export const CASE_FIELD_LABEL = 'text-[13px] leading-5 font-semibold text-field-label-foreground';
/** A lead value (Diagnosis, the referring doctor's diagnosis): 15px, never clamped. */
export const CASE_LEAD_TEXT = 'text-[15px] leading-[1.65]';
/** A group subheading inside a card. */
export const CASE_SUBHEADING = 'm-0 text-base leading-snug font-semibold text-foreground';
/** A long text clamps at this many lines, and only when at least `CASE_CLAMP_MIN_HIDDEN` lines would be hidden. */
export const CASE_CLAMP_LINES = 8;
export const CASE_CLAMP_MIN_HIDDEN = 3;
