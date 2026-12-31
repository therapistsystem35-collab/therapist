// @vitest-environment jsdom
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, describe, expect, it } from 'vitest';
import { enableDom } from '@/test/dom';
import type { PhoneCountryOption } from '@/lib/phone';
import { usePhoneLocalState } from './usePhoneLocalState';

const options: PhoneCountryOption[] = [
  { iso: 'LB', name: 'Lebanon', dial: '961', flag: '' },
  { iso: 'AE', name: 'United Arab Emirates', dial: '971', flag: '' },
];

let root: Root | null = null;
let state: ReturnType<typeof usePhoneLocalState> | null = null;

function Probe({ value }: { value: string }) {
  state = usePhoneLocalState(value, options);
  return null;
}

async function render(value: string): Promise<void> {
  if (!root) {
    enableDom();
    const container = document.createElement('div');
    document.body.append(container);
    root = createRoot(container);
  }
  await act(async () => root?.render(<Probe value={value} />));
}

afterEach(async () => {
  await act(async () => root?.unmount());
  root = null;
  state = null;
  document.body.innerHTML = '';
});

describe('usePhoneLocalState', () => {
  it('splits the starting value into country and grouped local number', async () => {
    await render('+971501234567');

    expect(state?.iso).toBe('AE');
    expect(state?.local).toBe('501 234 567');
    expect(state?.selected?.iso).toBe('AE');
  });

  it('splits again when the parent passes a value the field did not emit', async () => {
    await render('+96171123456');
    await act(async () => state?.setLocalError('Too short'));
    await render('+971501234567');

    expect(state?.iso).toBe('AE');
    expect(state?.local).toBe('501 234 567');
    expect(state?.localError).toBe('');
  });

  it('keeps the typed state when the parent echoes the emitted value', async () => {
    await render('+96171123456');
    let emitted = '';
    await act(async () => {
      state?.setLocal('71 123 45');
      emitted = state?.toE164('LB', '71 123 45') ?? '';
    });
    await render(emitted);

    expect(state?.local).toBe('71 123 45');
  });
});
