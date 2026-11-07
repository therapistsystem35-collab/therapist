// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { byRole, hasText } from '@/test/dom';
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
});
