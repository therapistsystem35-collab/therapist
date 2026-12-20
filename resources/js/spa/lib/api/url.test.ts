import { describe, expect, it } from 'vitest';
import { apiUrl, physioPatientUrl } from './url';

describe('apiUrl', () => {
  it('encodes each id segment and leaves the base alone', () => {
    expect(apiUrl('/admin/blog-posts', 'eyJpdi=+/x')).toBe('/admin/blog-posts/eyJpdi%3D%2B%2Fx');
    expect(apiUrl(physioPatientUrl('a/b'), 'documents', 'c=', 'url')).toBe('/physio/patients/a%2Fb/documents/c%3D/url');
  });

  it('answers the base when there is nothing to add', () => {
    expect(apiUrl('/physio/templates')).toBe('/physio/templates');
  });
});
