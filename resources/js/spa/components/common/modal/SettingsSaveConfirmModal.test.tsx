// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { byRole, hasText, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { SettingsSaveConfirmModal, type SettingsSaveConfirmModalProps } from './SettingsSaveConfirmModal';

async function modal(props: Partial<SettingsSaveConfirmModalProps> = {}) {
  const onCancel = vi.fn();
  const onConfirm = vi.fn();
  const page = await renderPage(<SettingsSaveConfirmModal open submitting={false} onCancel={onCancel} onConfirm={onConfirm} {...props} />);
  return { page, onCancel, onConfirm, text: () => byRole(page.root, 'alertdialog')?.textContent?.replace(/\s+/g, ' ') ?? '' };
}

describe('SettingsSaveConfirmModal', () => {
  it('names the section, confirms and cancels', async () => {
    const { page, onCancel, onConfirm, text } = await modal({ pendingSectionLabel: 'Working hours' });

    expect(text()).toContain('Apply changes to Working hours?');
    await press(byRole(page.root, 'button', 'Confirm save'));
    await press(byRole(page.root, 'button', 'Cancel'));
    expect(onConfirm).toHaveBeenCalledTimes(1);
    expect(onCancel).toHaveBeenCalledTimes(1);
  });

  it('falls back to "this section", and shows Saving… while it saves', async () => {
    const { page, text } = await modal({ pendingSectionLabel: null, submitting: true });

    expect(text()).toContain('Apply changes to this section?');
    expect(byRole(page.root, 'button', 'Saving…')?.hasAttribute('disabled')).toBe(true);
  });

  it('warns about appointments the time zone change touches, singular and plural', async () => {
    const { text } = await modal({ timezoneHint: true, pendingSaveAction: 'saveTimezone', upcomingScheduledCount: 2, completedOnZoneChangeCount: 1 });

    expect(text()).toContain('You have 2 upcoming appointments. Their times will not change.');
    expect(text()).toContain('1 appointment will be marked completed, because it has already ended in the new time zone.');
  });

  it('says nothing about appointments for another save, or with nothing affected', async () => {
    const other = await modal({ timezoneHint: true, pendingSaveAction: 'saveHours', upcomingScheduledCount: 2, completedOnZoneChangeCount: 3 });
    expect(hasText(other.page.root, 'upcoming appointment')).toBe(false);
    other.page.unmount();

    const none = await modal({ timezoneHint: true, pendingSaveAction: 'saveTimezone' });
    expect(hasText(none.page.root, 'upcoming appointment')).toBe(false);
    expect(hasText(none.page.root, 'marked completed')).toBe(false);
  });
});
