// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { byLabel, byRole, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { PasswordInput } from './PasswordInput';

describe('PasswordInput', () => {
  it('hides the password until asked, then shows it and offers to hide it again', async () => {
    const page = await renderPage(<PasswordInput aria-label="Password" defaultValue="s3cret" />);
    const field = byLabel(page.root, 'Password') as HTMLInputElement;
    expect(field.type).toBe('password');

    await press(byRole(page.root, 'button', 'Show password'));
    expect(field.type).toBe('text');
    expect(byRole(page.root, 'button', 'Hide password')?.getAttribute('aria-pressed')).toBe('true');

    await press(byRole(page.root, 'button', 'Hide password'));
    expect(field.type).toBe('password');
    expect(field.value).toBe('s3cret');
  });
});
