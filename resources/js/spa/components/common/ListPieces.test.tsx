// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { byRole, hasText } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { IdentityCell } from './IdentityCell';
import { EntityHeader } from './layout/EntityHeader';
import { SummaryStrip } from './SummaryStrip';

describe('IdentityCell', () => {
  it('shows the name and second line, with the initials as the avatar fallback', async () => {
    const page = await renderPage(<IdentityCell name="Maya Saab" subtitle="Sports" initials="MS" />, { panel: null });

    expect(hasText(page.root, 'Maya Saab')).toBe(true);
    expect(hasText(page.root, 'Sports')).toBe(true);
    expect(hasText(page.root, 'MS')).toBe(true);
    expect(byRole(page.root, 'link')).toBeNull();
    // Letter-stable soft color (not the muted default).
    expect(page.root.querySelector('[data-slot="avatar-fallback"]')?.className).toMatch(/bg-(?:primary|success|warning|destructive)\/(?:10|15)/);
  });

  it('gives every avatar the same fallback styling when a fixed tone is set', async () => {
    const page = await renderPage(
      <>
        <IdentityCell name="Maya Saab" initials="MS" tone="primary" />
        <IdentityCell name="Omar Khalil" initials="OK" tone="primary" />
      </>,
      { panel: null },
    );

    const [first, second] = Array.from(page.root.querySelectorAll('[data-slot="avatar-fallback"]'));
    expect(first.className).not.toBe('');
    expect(first.className).toBe(second.className);
  });

  it('makes the name a link to a panel page when it has one', async () => {
    const page = await renderPage(<IdentityCell name="Maya Saab" to="/admin-dashboard/therapist-details?therapist_id=7" />, { panel: 'admin' });

    expect(byRole(page.root, 'link', 'Maya Saab')?.getAttribute('href')).toBe('/admin-dashboard/therapist-details?therapist_id=7');
  });
});

describe('SummaryStrip', () => {
  it('reads as one line of label and number pairs', async () => {
    const page = await renderPage(<SummaryStrip label="Caseload summary" items={[{ label: 'Patients', value: '42' }, { label: 'Open cases', value: '17' }]} />, { panel: null });

    const strip = page.root.querySelector('[aria-label="Caseload summary"]') as HTMLElement;
    expect(strip.textContent).toContain('Patients');
    expect(strip.textContent).toContain('42');
    expect(strip.textContent).toContain('17');
    expect(strip.getAttribute('aria-busy')).toBeNull();
  });

  it('holds placeholders, never zeros, while loading', async () => {
    const page = await renderPage(<SummaryStrip label="Caseload summary" loading items={[{ label: 'Patients', value: '0' }]} />, { panel: null });

    const strip = page.root.querySelector('[aria-label="Caseload summary"]') as HTMLElement;
    expect(strip.getAttribute('aria-busy')).toBe('true');
    expect(strip.textContent).toContain('Patients');
    expect(strip.textContent).not.toMatch(/\d/);
  });
});

describe('EntityHeader', () => {
  it('puts a back link above the identity when it has one', async () => {
    const page = await renderPage(<EntityHeader back={{ to: '/admin-dashboard/therapists', label: 'Therapists' }} title="Maya Saab" meta="maya@example.test" />, { panel: 'admin' });

    expect(byRole(page.root, 'link', 'Therapists')?.getAttribute('href')).toBe('/admin-dashboard/therapists');
    expect(byRole(page.root, 'heading', 'Maya Saab')).not.toBeNull();
    expect(hasText(page.root, 'maya@example.test')).toBe(true);
  });

  it('shows just the identity without one, and keeps badges and actions', async () => {
    const page = await renderPage(<EntityHeader title="Maya Saab" badges={<span>Active</span>} actions={<button type="button">Edit</button>} />, { panel: null });

    expect(byRole(page.root, 'link')).toBeNull();
    expect(hasText(page.root, 'Active')).toBe(true);
    expect(byRole(page.root, 'button', 'Edit')).not.toBeNull();
  });

  it('does not nest a block inside a paragraph when the meta is a block', async () => {
    const page = await renderPage(<EntityHeader title="Maya" meta={<div>File F-1</div>} />, { panel: null });

    expect(page.root.querySelector('p div')).toBeNull();
  });
});
