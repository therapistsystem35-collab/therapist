// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { hasText } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { Field } from './Field';

describe('Field', () => {
  it('marks an optional field with "(optional)"', async () => {
    const page = await renderPage(
      <Field id="nickname" label="Nickname" optional>
        <input />
      </Field>,
      { panel: null },
    );

    expect(hasText(page.root, 'Nickname')).toBe(true);
    expect(hasText(page.root, '(optional)')).toBe(true);
  });

  it('does not say "(optional)" on a required field, or by default', async () => {
    const page = await renderPage(
      <>
        <Field id="name" label="Name" required>
          <input />
        </Field>
        <Field id="city" label="City">
          <input />
        </Field>
      </>,
      { panel: null },
    );

    expect(hasText(page.root, '(optional)')).toBe(false);
  });

  it('marks the control of a required field aria-required, and only that one', async () => {
    const page = await renderPage(
      <>
        <Field id="first" label="First name" required>
          <input />
        </Field>
        <Field id="middle" label="Middle name">
          <input />
        </Field>
      </>,
      { panel: null },
    );

    expect(page.root.querySelector('#first')?.getAttribute('aria-required')).toBe('true');
    expect(page.root.querySelector('#middle')?.hasAttribute('aria-required')).toBe(false);
  });
});
