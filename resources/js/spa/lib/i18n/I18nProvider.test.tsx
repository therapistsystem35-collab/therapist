// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { hasText, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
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

  it('reads Arabic right to left, and an unknown locale as English', async () => {
    const arabic = await renderPage(
      <I18nProvider locale="ar" catalog={{ admin: {} }}>
        <AdminTitle />
      </I18nProvider>,
    );
    expect(hasText(arabic.root, 'ar rtl')).toBe(true);
    arabic.unmount();

    const unknown = await renderPage(
      <I18nProvider locale="fr" catalog={{ admin: {} }}>
        <AdminTitle />
      </I18nProvider>,
    );
    expect(hasText(unknown.root, 'en ltr')).toBe(true);
  });
});
