/**
 * Typed mirror of `resources/css/react-theme.css`.
 * Prefer CSS vars / Tailwind `tl-*` utilities in components.
 * Use this for Chart.js, FullCalendar, SurveyJS, or inline style when a class is impossible.
 */

export type PanelTheme = 'admin' | 'physio' | 'patient';

export const brand = {
    admin: '#3E6AB3',
    adminHover: '#345A98',
    physio: '#1A6B9E',
    physioHover: '#155A7F',
    patient: '#0EA5E9',
    patientHover: '#0284C7',
} as const;

export const semantic = {
    success: '#639922',
    successBg: '#EAF3DE',
    successText: '#3B6D11',
    warning: '#B8791F',
    warningBg: '#FAEEDA',
    warningText: '#854F0B',
    error: '#DC2626',
    errorBg: '#FCEBEB',
    errorText: '#A32D2D',
    info: '#0369A1',
    infoBg: '#E0F2FE',
    infoText: '#0C4A6E',
    disabledBg: '#F3F4F6',
    disabledText: '#9CA3AF',
} as const;

export const surface = {
    bg: '#F8FAFC',
    bgStrong: '#F1F5F9',
    surface: '#FFFFFF',
    surfaceAlt: '#F1F5F9',
    text: '#0F172A',
    textMuted: '#6B7280',
    textSoft: '#94A3B8',
    border: '#E5E7EB',
    borderStrong: '#DBE3ED',
} as const;

/** 60-30-10: foundation / structure / accent */
export const ratio = {
    foundation: '60%',
    structure: '30%',
    accent: '10%',
} as const;

export const breakpoints = {
    sm: 640,
    md: 768,
    lg: 1024,
    xl: 1280,
    '2xl': 1536,
} as const;

export const zIndex = {
    base: 0,
    raised: 10,
    sticky: 20,
    dropdown: 30,
    overlay: 40,
    modal: 50,
    toast: 60,
    tooltip: 70,
} as const;

export function accentForPanel(panel: PanelTheme): string {
    return brand[panel];
}

/** CSS custom-property name helpers for style={{ color: 'var(--tl-accent)' }} */
export const cssVar = {
    accent: 'var(--tl-accent)',
    accentHover: 'var(--tl-accent-hover)',
    accentSoft: 'var(--tl-accent-soft)',
    bg: 'var(--tl-bg)',
    surface: 'var(--tl-surface)',
    text: 'var(--tl-text)',
    muted: 'var(--tl-text-muted)',
    border: 'var(--tl-border)',
    success: 'var(--tl-success)',
    warning: 'var(--tl-warning)',
    error: 'var(--tl-error)',
    info: 'var(--tl-info)',
} as const;
