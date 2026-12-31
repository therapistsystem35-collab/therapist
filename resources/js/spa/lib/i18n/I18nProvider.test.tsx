// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { hasText, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { getActiveNumerals } from './t';
import { I18nProvider, useLocale, useT, useTranslationGroups } from './I18nProvider';

function AdminTitle() {
  const ready = useTranslationGroups(['admin']);
  const translator = useT();
  const { locale, dir } = useLocale();
  return (
    <p>
      {locale} {dir} {ready ? translator.t('admin.admins.admins') : 'loading'}
    </p>
  );
}

describe('I18nProvider', () => {
  it('loads a missing group on demand, then translates from it', async () => {
    const page = await renderPage(
      <I18nProvider locale="en">
        <AdminTitle />
      </I18nProvider>,
    );

    await waitFor(() => hasText(page.root, 'en ltr Admins'), 'the admin group to load');
  });

  it('uses a preloaded group at once', async () => {
    const page = await renderPage(
      <I18nProvider locale="en" catalog={{ admin: { admins: { admins: 'Preloaded admins' } } }}>
        <AdminTitle />
      </I18nProvider>,
    );

    expect(hasText(page.root, 'en ltr Preloaded admins')).toBe(true);
  });

  it('reads Arabic right to left, French left to right, and an unknown locale as English', async () => {
    const arabic = await renderPage(
      <I18nProvider locale="ar" catalog={{ admin: {} }}>
        <AdminTitle />
      </I18nProvider>,
    );
    expect(hasText(arabic.root, 'ar rtl')).toBe(true);
    arabic.unmount();

    const french = await renderPage(
      <I18nProvider locale="fr" catalog={{ admin: {} }}>
        <AdminTitle />
      </I18nProvider>,
    );
    expect(hasText(french.root, 'fr ltr')).toBe(true);
    french.unmount();

    const unknown = await renderPage(
      <I18nProvider locale="de" catalog={{ admin: {} }}>
        <AdminTitle />
      </I18nProvider>,
    );
    expect(hasText(unknown.root, 'en ltr')).toBe(true);
  });

  it('scopes Latin digits to the numerals prop and exposes it', async () => {
    const Count = () => {
      const { t, tChoice } = useT();
      const { numerals } = useLocale();
      const countKey = 'x.n';
      const lineKey = 'x.k';
      return (
        <p>
          {numerals} {tChoice(countKey, 12)} {t(lineKey, { n: 7 })}
        </p>
      );
    };
    const catalog = { x: { n: ':count items', k: 'No :n' } };
    const latn = await renderPage(
      <I18nProvider locale="ar" numerals="latn" catalog={catalog}>
        <Count />
      </I18nProvider>,
    );
    expect(hasText(latn.root, 'latn 12 items No 7')).toBe(true);
    expect(getActiveNumerals()).toBe('latn');
    latn.unmount();

    const arab = await renderPage(
      <I18nProvider locale="ar" catalog={catalog}>
        <Count />
      </I18nProvider>,
    );
    expect(hasText(arab.root, 'arab ١٢ items No ٧')).toBe(true);
    expect(getActiveNumerals()).toBe('arab');
  });
});
