// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { byLabel, byRole, press, typeInto } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { I18nProvider } from '@/lib/i18n/I18nProvider';
import { TimeField } from './TimeField';

describe('TimeField', () => {
  it('sends each part as a patch: hour, minute, then AM or PM', async () => {
    const onChange = vi.fn();
    const page = await renderPage(<TimeField id="start" value={{ hour: '9', minute: '00', period: 'AM' }} onChange={onChange} />);

    expect((byLabel(page.root, 'Hour') as HTMLInputElement).id).toBe('start');
    await typeInto(byLabel(page.root, 'Hour'), '10');
    await typeInto(byLabel(page.root, 'Minute'), '30');
    await press(byRole(page.root, 'radio', 'PM'));

    expect(onChange.mock.calls).toEqual([[{ hour: '10' }], [{ minute: '30' }], [{ period: 'PM' }]]);
  });

  it('turns both boxes off when disabled', async () => {
    const page = await renderPage(<TimeField value={{ hour: '9', minute: '00', period: 'AM' }} onChange={() => undefined} disabled />);

    expect(byLabel(page.root, 'Hour')?.hasAttribute('disabled')).toBe(true);
    expect(byLabel(page.root, 'Minute')?.hasAttribute('disabled')).toBe(true);
  });

  it('labels the period buttons in Arabic and keeps AM / PM as values', async () => {
    const onChange = vi.fn();
    const page = await renderPage(
      <I18nProvider locale="ar" catalog={{ kit: { time_field: { am: 'ص', pm: 'م' } } }}>
        <TimeField value={{ hour: '9', minute: '00', period: 'AM' }} onChange={onChange} />
      </I18nProvider>,
    );

    await press(byRole(page.root, 'radio', 'م'));

    expect(onChange.mock.calls).toEqual([[{ period: 'PM' }]]);
  });
});
