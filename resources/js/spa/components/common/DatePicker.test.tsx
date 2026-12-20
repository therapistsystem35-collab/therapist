// @vitest-environment jsdom
import { act } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { byRole, hasText, press, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { DatePicker } from './DatePicker';

async function openCalendar(root: HTMLElement, name: string | RegExp) {
  await press(byRole(root, 'button', name));
  return waitFor(() => byRole(root, 'dialog'), 'the calendar');
}

function day(root: ParentNode, label: RegExp): HTMLElement | null {
  return byRole(root, 'button', label);
}

describe('DatePicker', () => {
  it('shows the placeholder, then the picked day, and sends it as yyyy-MM-dd', async () => {
    const onChange = vi.fn();
    const page = await renderPage(<DatePicker aria-label="Appointment date" defaultValue="2026-11-04" onChange={onChange} />);
    expect(hasText(page.root, 'Nov 4, 2026')).toBe(true);

    const calendar = await openCalendar(page.root, 'Appointment date');
    await press(day(calendar, /November 9th, 2026/));

    expect(onChange).toHaveBeenCalledWith('2026-11-09');
    expect(byRole(page.root, 'dialog')).toBeNull();
    expect(hasText(page.root, 'Nov 9, 2026')).toBe(true);
  });

  it('reads "Pick a date" without a value, and ignores a value that is not a date', async () => {
    const page = await renderPage(<DatePicker aria-label="Date of birth" value="not-a-date" />);

    expect(byRole(page.root, 'button', 'Date of birth')?.textContent).toBe('Pick a date');
  });

  it('turns off the days outside min and max', async () => {
    const page = await renderPage(<DatePicker aria-label="Follow-up" defaultValue="2026-11-10" min="2026-11-05" max="2026-11-20" />);
    const calendar = await openCalendar(page.root, 'Follow-up');

    expect(day(calendar, /November 4th, 2026/)?.hasAttribute('disabled')).toBe(true);
    expect(day(calendar, /November 5th, 2026/)?.hasAttribute('disabled')).toBe(false);
    expect(day(calendar, /November 21st, 2026/)?.hasAttribute('disabled')).toBe(true);
  });

  it('clears an optional date, and offers no Clear when the date is required', async () => {
    const onChange = vi.fn();
    const optional = await renderPage(<DatePicker aria-label="Discharge date" defaultValue="2026-11-04" onChange={onChange} />);
    await press(byRole(await openCalendar(optional.root, 'Discharge date'), 'button', 'Clear'));
    expect(onChange).toHaveBeenCalledWith('');
    expect(hasText(optional.root, 'Pick a date')).toBe(true);
    optional.unmount();

    const required = await renderPage(<DatePicker aria-label="Start date" defaultValue="2026-11-04" required />);
    expect(byRole(await openCalendar(required.root, 'Start date'), 'button', 'Clear')).toBeNull();
  });

  it('carries the value into the form, and opens the calendar when the form finds it missing', async () => {
    const page = await renderPage(
      <form>
        <DatePicker aria-label="Start date" name="start_date" required />
      </form>,
    );
    const hidden = page.root.querySelector<HTMLInputElement>('input[name="start_date"]');
    expect(hidden?.value).toBe('');

    await act(async () => {
      page.root.querySelector('form')?.reportValidity();
    });
    expect(byRole(page.root, 'dialog')).not.toBeNull();
  });

  it('offers month and year selects by default, and none with captionLayout="label"', async () => {
    const dropdown = await renderPage(<DatePicker aria-label="Date of birth" defaultValue="2026-11-04" />);
    const withSelects = await openCalendar(dropdown.root, 'Date of birth');
    expect(withSelects.querySelectorAll('select')).toHaveLength(2);
    dropdown.unmount();

    const label = await renderPage(<DatePicker aria-label="Follow-up" defaultValue="2026-11-04" captionLayout="label" />);
    const plain = await openCalendar(label.root, 'Follow-up');
    expect(plain.querySelectorAll('select')).toHaveLength(0);
  });

  it('sends the picked day as yyyy-MM-dd with captionLayout="label"', async () => {
    const onChange = vi.fn();
    const page = await renderPage(<DatePicker aria-label="Follow-up" defaultValue="2026-11-04" captionLayout="label" onChange={onChange} />);
    await press(day(await openCalendar(page.root, 'Follow-up'), /November 12th, 2026/));

    expect(onChange).toHaveBeenCalledWith('2026-11-12');
  });
});
