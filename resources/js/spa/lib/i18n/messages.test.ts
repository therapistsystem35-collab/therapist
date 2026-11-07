import { describe, expect, it, vi } from 'vitest';
import { documentGroups, kitCatalog, loadGroups } from './messages';

describe('documentGroups', () => {
  it('preloads the shared groups plus the panel group', () => {
    expect(documentGroups('physio', '/physio-dashboard')).toEqual(['portal', 'account', 'physio']);
    expect(documentGroups('admin', '/admin-dashboard/leads')).toEqual(['portal', 'account', 'admin']);
  });

  it('adds nothing for a document without a panel, and the dev group on the kit showcase', () => {
    expect(documentGroups(null, '/login')).toEqual(['portal', 'account']);
    expect(documentGroups('booking', '/book/demo')).toEqual(['portal', 'account']);
    expect(documentGroups('physio', '/_components/buttons')).toEqual(['portal', 'account', 'physio', 'dev']);
  });
});

describe('loadGroups', () => {
  it('loads the lazy groups of a locale', async () => {
    const catalog = await loadGroups('en', ['admin', 'portal']);

    expect(Object.keys(catalog)).toEqual(['admin', 'portal']);
    expect(catalog.admin).toMatchObject({ admins: { admins: 'Admins' } });
  });

  it('refuses a group the browser does not ship', async () => {
    await expect(loadGroups('en', ['booking'])).rejects.toThrow('Unknown translation group "booking" for "en"');
  });

  it('bundles the kit labels for both locales', () => {
    expect(kitCatalog('en').kit).toBeTypeOf('object');
    expect(kitCatalog('ar').kit).toBeTypeOf('object');
  });
});

describe('t', () => {
  it('returns the key until a provider sets a translator', async () => {
    vi.resetModules();
    const { t, tChoice } = await import('./t');

    expect(t('admin.admins.admins')).toBe('admin.admins.admins');
    expect(tChoice('admin.admins.admins', 2)).toBe('admin.admins.admins');
  });
});
