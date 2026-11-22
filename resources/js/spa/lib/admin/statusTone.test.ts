import { describe, expect, it } from 'vitest';
import { ADMIN_STATUS, errorTypeStatus, isNoneValue, resolveStatus, statusTone } from './statusTone';

describe('statusTone', () => {
  it('maps the server variants', () => {
    expect(statusTone('success')).toBe('success');
    expect(statusTone('warning')).toBe('warning');
    expect(statusTone('danger')).toBe('danger');
    expect(statusTone('info')).toBe('info');
    expect(statusTone('primary')).toBe('primary');
    expect(statusTone('gray')).toBe('neutral');
    expect(statusTone('neutral')).toBe('neutral');
  });

  it('falls back for unknown values', () => {
    expect(statusTone('nope')).toBe('neutral');
    expect(statusTone('nope', 'danger')).toBe('danger');
    expect(statusTone(undefined, 'danger')).toBe('danger');
    expect(statusTone('toString')).toBe('neutral');
  });
});

describe('the admin status map', () => {
  it('gives every status one tone, icon and label key', () => {
    for (const [key, entry] of Object.entries(ADMIN_STATUS)) {
      expect(entry.labelKey).toBe(`admin.ui.status.${key}`);
      expect(entry.icon).toBeDefined();
    }
  });

  it('settles the recon flags: one colour per status', () => {
    expect(ADMIN_STATUS.overdue.tone).toBe('danger');
    expect(ADMIN_STATUS.refunded.tone).toBe('neutral');
    expect(ADMIN_STATUS.expired.tone).toBe('danger');
    expect(ADMIN_STATUS.suspended.tone).toBe('danger');
    expect(ADMIN_STATUS.inactive.tone).toBe('neutral');
    expect(ADMIN_STATUS.disabled.tone).toBe('neutral');
    expect(ADMIN_STATUS.pending_activation.tone).not.toBe(ADMIN_STATUS.awaiting_first_login.tone);
  });

  it('resolves a server value or alias to a key', () => {
    expect(resolveStatus('Pending activation')).toBe('pending_activation');
    expect(resolveStatus('In grace')).toBe('in_grace');
    expect(resolveStatus('Free trial')).toBe('free_trial');
    expect(resolveStatus('Not contacted')).toBe('not_contacted');
    expect(resolveStatus('csp.violation')).toBe('csp_violation');
    expect(resolveStatus('toString')).toBeNull();
    expect(resolveStatus(null)).toBeNull();
  });

  it('classes a system error type', () => {
    expect(errorTypeStatus('csp.violation')).toBe('csp_violation');
    expect(errorTypeStatus('exception.uncaught')).toBe('uncaught_exception');
    expect(errorTypeStatus('whatsapp.send_failed')).toBe('job_failed');
    expect(errorTypeStatus('notification.skipped_no_phone')).toBe('skipped');
    expect(errorTypeStatus('something.else')).toBe('other_error');
  });

  it('keeps plan current and highlighted apart from active', () => {
    expect(ADMIN_STATUS.current.tone).toBe('primary');
    expect(ADMIN_STATUS.highlighted.tone).toBe('primary');
    expect(ADMIN_STATUS.active.tone).toBe('success');
    expect(resolveStatus('Highlighted')).toBe('highlighted');
  });

  it('maps the WhatsApp delivery statuses', () => {
    expect(ADMIN_STATUS.queued.tone).toBe('neutral');
    expect(ADMIN_STATUS.sent.tone).toBe('info');
    expect(ADMIN_STATUS.delivered.tone).toBe('success');
    expect(ADMIN_STATUS.read.tone).toBe('success');
    expect(ADMIN_STATUS.not_sent.tone).toBe('danger');
    expect(resolveStatus('Not sent')).toBe('not_sent');
  });

  it('treats "None" and "No subscription" as an absence', () => {
    expect(isNoneValue('None')).toBe(true);
    expect(isNoneValue('No subscription')).toBe(true);
    expect(isNoneValue(null)).toBe(true);
    expect(isNoneValue('Active')).toBe(false);
  });
});
