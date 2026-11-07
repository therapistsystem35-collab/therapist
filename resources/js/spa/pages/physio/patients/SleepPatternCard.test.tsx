// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { bodyOf, invalid } from '@/test/api';
import { byLabel, byRole, hasText, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { SleepPatternCard } from './SleepPatternCard';

const SAVE = 'PUT /physio/patients/p1/sleep-pattern';

describe('SleepPatternCard', () => {
  it('starts from the saved text, and saves only once it was edited', async () => {
    const page = await renderPage(<SleepPatternCard patientId="p1" saved="Wakes twice a night." />, { routes: { [SAVE]: { data: { sleep_pattern: 'Wakes twice.' } } } });
    expect((byLabel(page.root, 'Sleep pattern') as HTMLTextAreaElement).value).toBe('Wakes twice a night.');
    expect(byRole(page.root, 'button', 'Save')?.hasAttribute('disabled')).toBe(true);

    await typeInto(byLabel(page.root, 'Sleep pattern'), 'Wakes twice.');
    await press(byRole(page.root, 'button', 'Save'));

    await waitFor(() => page.api.calls(SAVE).length === 1);
    expect(bodyOf(page.api.last(SAVE))).toEqual({ sleepPatternForm: 'Wakes twice.' });
  });

  it('shows the 422 under the field', async () => {
    const page = await renderPage(<SleepPatternCard patientId="p1" saved={null} />, { routes: { [SAVE]: invalid({ sleepPatternForm: ['The sleep pattern may not be greater than 5000 characters.'] }) } });

    await typeInto(byLabel(page.root, 'Sleep pattern'), 'x');
    await press(byRole(page.root, 'button', 'Save'));

    await waitFor(() => hasText(page.root, 'The sleep pattern may not be greater than 5000 characters.'));
  });
});
