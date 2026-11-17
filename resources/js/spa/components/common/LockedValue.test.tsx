// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { renderPage } from '@/test/renderPage';
import { LockedValue } from './LockedValue';

describe('LockedValue', () => {
  it('stays a read-only field in both looks, and keeps a phone number left to right only when asked', async () => {
    const page = await renderPage(
      <>
        <LockedValue id="lv-default" value="Rana" />
        <LockedValue id="lv-record" appearance="record" ltr value="+961 70 123 456" />
        <LockedValue id="lv-address" appearance="record" multiline value="" />
      </>,
      { panel: null },
    );

    const plain = page.root.querySelector('#lv-default');
    const record = page.root.querySelector('#lv-record');
    const address = page.root.querySelector('#lv-address');
    expect(plain?.hasAttribute('readonly')).toBe(true);
    expect(plain?.hasAttribute('dir')).toBe(false);
    expect(record?.hasAttribute('readonly')).toBe(true);
    expect(record?.getAttribute('dir')).toBe('ltr');
    expect(address?.tagName).toBe('TEXTAREA');
    expect(address?.getAttribute('placeholder')).toBe('—');
  });
});
