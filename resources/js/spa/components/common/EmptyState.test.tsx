// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { byRole, hasText, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { Button } from './Button';
import { EmptyState } from './EmptyState';

describe('EmptyState', () => {
  it('announces a true-empty list with its title, description and action', async () => {
    const page = await renderPage(<EmptyState title="No patients yet" description="Add your first patient to start." action={<Button>Add patient</Button>} />);
    const status = byRole(page.root, 'status');

    expect(byRole(status!, 'heading', 'No patients yet')).not.toBeNull();
    expect(hasText(status!, 'Add your first patient to start.')).toBe(true);
    expect(byRole(status!, 'button', 'Add patient')).not.toBeNull();
  });

  it('shows no action and no empty description for filtered no-results', async () => {
    const page = await renderPage(<EmptyState title="No patients match these filters" description="" action={null} />);
    const status = byRole(page.root, 'status');

    expect(byRole(status!, 'heading', 'No patients match these filters')).not.toBeNull();
    expect(byRole(status!, 'button')).toBeNull();
    expect(status!.querySelectorAll('p')).toHaveLength(0);
  });

  it('keeps the default look unless asked for the physio appearance', async () => {
    const page = await renderPage(<EmptyState title="No notes" />, { panel: null });

    expect(byRole(page.root, 'status')?.className).not.toContain('py-16');
  });

  it('draws the physio appearance, compact or full', async () => {
    const page = await renderPage(
      <>
        <EmptyState appearance="physio" title="No history" description="Nothing recorded yet." />
        <EmptyState appearance="physio" size="compact" title="No notes" />
      </>,
      { panel: null },
    );
    const [full, compact] = Array.from(page.root.querySelectorAll('[data-slot="empty"]'));

    expect(full?.className).toContain('py-16');
    expect(compact?.className).toContain('py-6');
    expect(hasText(page.root, 'Nothing recorded yet.')).toBe(true);
  });

  it('renders the dashed add footer and runs its click', async () => {
    const onClick = vi.fn();
    const page = await renderPage(<EmptyState appearance="physio" size="compact" title="No notes" addAction={{ label: 'Add note', onClick }} />, { panel: null });

    await press(byRole(page.root, 'button', /Add note/));
    expect(onClick).toHaveBeenCalledTimes(1);
  });
});

