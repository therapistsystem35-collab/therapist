// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { byRole, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { ChoiceGroup } from './ChoiceGroup';

const options = [
  { value: 'patient', label: 'Patient', hint: 'The person booked is the patient.' },
  { value: 'guardian', label: 'Guardian', hint: 'A parent books for a child.' },
  { value: 'staff', label: 'Staff', disabled: true },
];

describe('ChoiceGroup', () => {
  it('names each card by its label and hint, and marks the chosen one', async () => {
    const page = await renderPage(<ChoiceGroup label="Accept as" value="patient" onChange={() => undefined} options={options} />);

    expect(byRole(page.root, 'radiogroup', 'Accept as')).not.toBeNull();
    expect(byRole(page.root, 'radio', /^Patient.*The person booked is the patient\.$/)?.getAttribute('aria-checked')).toBe('true');
    expect(byRole(page.root, 'radio', /^Guardian/)?.getAttribute('aria-checked')).toBe('false');
  });

  it('picks another choice, but not a disabled one', async () => {
    const onChange = vi.fn();
    const page = await renderPage(<ChoiceGroup label="Accept as" value="patient" onChange={onChange} options={options} />);

    await press(byRole(page.root, 'radio', /^Guardian/));
    await press(byRole(page.root, 'radio', 'Staff'));

    expect(onChange.mock.calls).toEqual([['guardian']]);
  });
});
