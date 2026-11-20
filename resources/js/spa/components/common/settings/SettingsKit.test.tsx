// @vitest-environment jsdom
import { useState } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { byRole, hasText, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { DangerOutlineButton } from './DangerOutlineButton';
import { SettingsRadioPills } from './SettingsRadioPills';
import { SettingsFact, SettingsFacts, SettingsSwitchRow } from './SettingsRows';

const options = [
  { value: 'a', label: 'First' },
  { value: 'b', label: 'Second' },
];

describe('SettingsRadioPills', () => {
  it('is a radiogroup that reports only a different pick and leaves the value to the caller', async () => {
    const onChange = vi.fn();
    const page = await renderPage(<SettingsRadioPills label="Timing" value="a" options={options} onChange={onChange} />);
    expect(byRole(page.root, 'radiogroup', 'Timing')).not.toBeNull();
    expect(byRole(page.root, 'radio', 'First')?.getAttribute('aria-checked')).toBe('true');

    await press(byRole(page.root, 'radio', 'First'));
    expect(onChange).not.toHaveBeenCalled();

    await press(byRole(page.root, 'radio', 'Second'));
    expect(onChange).toHaveBeenCalledWith('b');
    expect(byRole(page.root, 'radio', 'First')?.getAttribute('aria-checked')).toBe('true');
  });
});

describe('SettingsSwitchRow', () => {
  it('names the switch by its title and reports the new state', async () => {
    function Harness() {
      const [on, setOn] = useState(false);
      return <SettingsSwitchRow title="Use it" description="Does a thing." checked={on} onChange={setOn} />;
    }
    const page = await renderPage(<Harness />);
    expect(hasText(page.root, 'Does a thing.')).toBe(true);

    await press(byRole(page.root, 'switch', 'Use it'));

    expect(byRole(page.root, 'switch', 'Use it')?.getAttribute('aria-checked')).toBe('true');
  });
});

describe('SettingsFacts', () => {
  it('lists each fact with its label', async () => {
    const page = await renderPage(<SettingsFacts><SettingsFact label="Never affected">Your own exercises.</SettingsFact></SettingsFacts>);

    expect(byRole(page.root, 'listitem')?.textContent).toBe('Never affectedYour own exercises.');
  });
});

describe('DangerOutlineButton', () => {
  it('is a button that clicks through', async () => {
    const onClick = vi.fn();
    const page = await renderPage(<DangerOutlineButton onClick={onClick}>Log out</DangerOutlineButton>);

    await press(byRole(page.root, 'button', 'Log out'));

    expect(onClick).toHaveBeenCalledTimes(1);
  });
});
