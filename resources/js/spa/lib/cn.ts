import { clsx, type ClassValue } from 'clsx';
import { extendTailwindMerge } from 'tailwind-merge';

/**
 * The app's own theme steps (tokens.css), so `text-label` merges as a font size, not a color,
 * and the legacy page/skin shadow and radius names below merge as a shadow / radius, not as a color.
 */
const twMerge = extendTailwindMerge({
  extend: {
    theme: {
      text: ['label', 'error', 'page-title', 'section-title'],
      shadow: [
        'card', 'overlay', 'focus', 'modal', 'chevron',
        // kit opt-in looks (CSS → Tailwind track, batch 2)
        'switch-thumb',
        // legacy page/skin variables named in tokens.css for the CSS → Tailwind track
        'patient-shell-menu', 'patient-shell-nav-bar', 'pt-xs', 'tl-button',
        'tl-button-hover',
        // auth (batch 5)
        'login-card', 'login-danger-focus', 'login-focus', 'login-home', 'login-home-focus', 'login-home-hover',
        'login-ring-2', 'login-ring-3',
        // booking (batch 6; booking-public.css @theme)
        'tl-soft', 'tl-input-focus', 'tl-input-danger', 'tl-avatar-ring', 'tl-flag', 'tl-today', 'tl-swatch-open',
        'tl-locale-menu',
        // patient case detail (batch 4)
        'pt-case-paid', 'pt-case-stat', 'pt-case-chart',
        // patient profile (batch 4)
        'pt-prof-theme-trigger', 'pt-prof-theme-trigger-hover', 'pt-prof-theme-trigger-ring',
        // physio templates (batch 3; tokens.css)
        'tpl-toolbar', 'tpl-card', 'tpl-card-hover', 'tpl-corner-hover', 'tpl-icon',
      ],
      radius: [
        'modal',
        'login-card', 'login-input', 'patient-shell-account', 'patient-shell-avatar', 'patient-shell-badge',
        'patient-shell-content', 'patient-shell-lang', 'patient-shell-menu-item', 'patient-shell-menu',
        'patient-shell-nav-link', 'patient-shell-nav', 'patient-shell-signout', 'patient-shell-trigger',
        'rm', 'shell-meter',
        // booking (batch 6; booking-public.css @theme)
        'brand-control', 'brand-card',
        // physio reminders (batch 3)
        'physio-sm', 'rm-pill',
        // physio templates (batch 3; tokens.css)
        'tpl-button',
      ],
      // Named so twMerge keeps them out of other groups; tokens.css lists the variables they map to.
      color: [
        'appt-fc-border', 'appt-fc-brand-blue', 'appt-fc-header-bg', 'appt-fc-hover', 'appt-fc-muted',
        'appt-fc-text', 'appt-fc-today', 'appt-now', 'appt-online-accent', 'appt-online-pill-bg',
        'appt-pending-bg', 'appt-pending-border', 'appt-pending-text', 'appt-status-cancelled-bg',
        'appt-status-cancelled-text', 'appt-status-completed-bg', 'appt-status-completed-text',
        'appt-status-missed-bg', 'appt-status-missed-text', 'appt-status-scheduled-bg',
        'appt-status-scheduled-text', 'brand-rail',
        'login-accent', 'login-accent-hover',
        'login-accent-soft', 'login-border', 'login-border-hover', 'login-danger', 'login-danger-soft',
        'login-disabled', 'login-notice', 'login-notice-soft', 'login-success', 'login-success-soft',
        'login-surface', 'login-text', 'login-text-muted', 'patient-shell-avatar-bg',
        'patient-shell-badge-bg', 'patient-shell-badge-fg', 'patient-shell-base-text',
        'patient-shell-footer-bg', 'patient-shell-sheet-overlay', 'patient-shell-signout-bg',
        'patient-shell-signout-hover-bg', 'patient-shell-signout-hover-border',
        'patient-shell-signout-hover-fg', 'placeholder', 'pt-border', 'pt-border-strong', 'pt-panel-accent',
        'pt-panel-accent-soft', 'pt-panel-border', 'pt-panel-card-bg-elevated', 'pt-panel-input-bg',
        'pt-panel-input-border', 'pt-panel-sidebar-border', 'pt-panel-sidebar-text', 'pt-panel-surface',
        'pt-panel-surface-alt', 'pt-panel-text', 'pt-panel-text-muted', 'pt-panel-topbar-bg', 'pt-primary',
        'pt-primary-border', 'pt-primary-dark', 'pt-primary-soft', 'pt-surface', 'pt-surface-muted',
        'pt-surface-subtle', 'pt-text', 'pt-text-muted', 'pt-text-secondary', 'rm-amber', 'rm-amber-soft',
        'rm-bar-idle', 'rm-blue', 'rm-blue-ink', 'rm-blue-soft', 'rm-green', 'rm-green-soft', 'rm-muted-ink',
        'rm-muted-soft', 'rm-red', 'rm-red-soft', 'rm-step-color', 'rm-teal', 'rm-teal-soft',
        'shell-body-bg', 'td-empty-icon-color', 'td-empty-icon-surface', 'td-empty-muted', 'td-empty-title',
        'tl-empty-icon-color', 'tl-empty-icon-surface', 'tl-empty-muted', 'tl-empty-title',
        'tl-heartbeat-color', 'tl-page-loader-dark', 'tl-scroll-thumb',
        // auth (batch 5)
        'login-heartbeat', 'login-home-border', 'login-home-surface', 'login-notice-edge',
        // booking (batch 6; booking-public.css @theme)
        'tl-surface', 'tl-primary', 'tl-primary-hover', 'tl-blue', 'tl-blue-dark', 'tl-blue-deep', 'tl-green',
        'tl-green-dark', 'tl-navy', 'tl-text', 'tl-muted', 'tl-line', 'tl-border', 'tl-page', 'tl-tint',
        'tl-pale-green', 'tl-danger', 'tl-pale-danger', 'tl-warn', 'tl-pale-warn', 'tl-page-soft', 'tl-focus-ring',
        'tl-primary-ring', 'tl-primary-ring-strong', 'tl-primary-tint', 'tl-primary-tint-strong', 'tl-primary-disabled',
        'tl-danger-deep', 'tl-danger-ink', 'tl-danger-edge', 'tl-locale-icon', 'tl-locale-menu-border',
        'tl-locale-code-active', 'tl-flag-bg', 'tl-pill-border', 'tl-day-off', 'tl-day-past', 'tl-day-beyond-border',
        'tl-swatch-beyond-border', 'tl-day-open', 'tl-day-open-hover', 'tl-day-open-active',
        // patient pages (batch 4; patient-tokens.css)
        'pt-crumb-text', 'pt-crumb-link', 'pt-crumb-link-hover', 'pt-badge-success-bg', 'pt-badge-success-text',
        'pt-badge-success-border', 'pt-badge-muted-bg', 'pt-badge-muted-text', 'pt-badge-muted-border',
        'pt-badge-closed-bg', 'pt-badge-closed-text', 'pt-badge-closed-border', 'pt-td-card-text',
        'pt-td-card-hover-border', 'pt-td-btn-bg', 'pt-td-btn-border', 'pt-td-btn-text', 'pt-td-btn-hover-bg',
        'pt-td-btn-hover-border', 'pt-home-amber-bg', 'pt-home-amber-border', 'pt-home-amber-text', 'pt-home-amber-dot',
        'pt-home-stat-divider', 'patient-shell-email-text', 'patient-shell-lang-hover-border', 'patient-shell-lang-focus-border',
        // patient case detail (batch 4; patient-tokens.css "Case detail")
        'pt-case-ink', 'pt-case-row-hover', 'pt-case-thead-bg', 'pt-case-row-border', 'pt-case-btn-hover-bg',
        'pt-case-btn-hover-border', 'pt-case-card-bg', 'pt-case-card-border', 'pt-case-card-btn-bg', 'pt-case-card-btn-border',
        'pt-case-dot-red', 'pt-case-dot-amber', 'pt-case-dot-green', 'pt-case-dot-neutral', 'pt-case-paid-bg',
        'pt-case-paid-text', 'pt-case-paid-border', 'pt-case-paid-dot', 'pt-case-unpaid-bg', 'pt-case-unpaid-text',
        'pt-case-unpaid-border', 'pt-case-unpaid-dot',
        // patient profile (batch 4)
        'pt-prof-theme-trigger-border-hover', 'pt-prof-theme-trigger-border-active',
        'pt-prof-card-bg', 'pt-prof-card-border', 'pt-prof-card-hover', 'pt-prof-divider', 'pt-prof-icon', 'pt-prof-icon-bg',
        'pt-prof-icon-border', 'pt-prof-title', 'pt-prof-text-muted', 'pt-prof-text-faint', 'pt-prof-chevron-open',
        'pt-prof-label', 'pt-prof-error', 'pt-prof-invalid', 'pt-prof-input-text', 'pt-prof-input-bg', 'pt-prof-input-border',
        'pt-prof-input-border-hover', 'pt-prof-input-border-focus', 'pt-prof-placeholder', 'pt-prof-select-empty', 'pt-prof-option-text', 'pt-prof-flag-bg', 'pt-prof-phone-flag-bg', 'pt-prof-phone-error', 'pt-prof-select-chevron', 'pt-prof-btn-bg',
        'pt-prof-btn-border', 'pt-prof-btn-hover-bg', 'pt-prof-btn-hover-border', 'pt-prof-switch-off',
        'pt-prof-section-title', 'pt-prof-theme-muted', 'pt-prof-theme-text',
        // physio reminders (batch 3; reminders-skin.css)
        'physio-text', 'physio-muted', 'physio-border', 'physio-surface', 'physio-surface-muted', 'physio-table-head',
        'physio-table-hover', 'physio-primary', 'physio-primary-hover', 'physio-primary-soft-bg',
        'physio-primary-border-soft', 'physio-primary-tint', 'tl-panel-input-bg', 'tl-panel-input-text',
        'tl-panel-input-border', 'tl-panel-accent-contrast',
        // admin / panel shell (batch 7; panel-theme.css)
        'brief-meter-card', 'brief-meter-label', 'brief-meter-count', 'brief-meter-track', 'brief-meter-fill',
        // physio templates (batch 3; tokens.css)
        'tpl-title', 'tpl-line', 'tpl-soft', 'tpl-divider', 'tpl-muted', 'tpl-subtle', 'tpl-faint', 'tpl-edge', 'tpl-edge-strong',
        'tpl-corner-ink', 'tpl-card-hover-line', 'tpl-primary-tint', 'tpl-primary-line', 'tpl-active', 'tpl-active-ink',
        'tpl-danger', 'tpl-danger-deep', 'tpl-danger-soft', 'tpl-danger-tint', 'tpl-danger-line', 'tpl-danger-line-strong',
        'tpl-overlay', 'tpl-overlay-dark', 'sk-gray-500', 'sk-gray-900', 'sk-neutral-bg', 'sk-neutral-line', 'sk-danger-ink',
        'sk-danger-line', 'sk-dial-line', 'sk-pill-line', 'sk-pill-bg', 'sk-pill-ink', 'sk-pill-on-ink', 'sk-pill-on-bg', 'sk-rule',
        'sk-rule-body', 'sk-faint-bg', 'sk-faint-ink', 'tpl-dialog-text', 'tpl-dialog-danger-edge', 'tpl-dialog-danger-title',
      ],
      spacing: ['page-gutter'],
      container: ['content'],
    },
  },
});

/**
 * cn() — class merging. Pass base, variant, size, then the caller's className, in that order,
 * so later utilities win conflicts.
 */
export function cn(...inputs: ClassValue[]): string {
  return twMerge(clsx(inputs));
}
