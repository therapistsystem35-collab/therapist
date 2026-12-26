// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { byRole, textOf } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { Button } from './Button';
import { Card } from './Card';
import { ChartCard } from './ChartCard';

describe('Card', () => {
  it('puts headerActions beside the title and actions in the footer', async () => {
    const page = await renderPage(
      <Card title="Upcoming" headerActions={<Button>View all</Button>} actions={<Button>Book</Button>}>
        <p>Body</p>
      </Card>,
      { panel: null },
    );

    const header = byRole(page.root, 'heading', 'Upcoming')?.closest('[data-slot="card-header"]');
    const footer = page.root.querySelector('[data-slot="card-footer"]');
    expect(textOf(header)).toContain('View all');
    expect(textOf(header)).not.toContain('Book');
    expect(textOf(footer)).toBe('Book');
  });

  it('shows a header for actions alone', async () => {
    const page = await renderPage(<Card headerActions={<Button>Export</Button>}>Body</Card>, { panel: null });

    expect(textOf(page.root.querySelector('[data-slot="card-header"]'))).toBe('Export');
  });

  it('builds ChartCard on Card, with its actions in the header', async () => {
    const page = await renderPage(<ChartCard title="Revenue" actions={<Button>Export</Button>}><p>chart</p></ChartCard>, { panel: null });

    const header = byRole(page.root, 'heading', 'Revenue')?.closest('[data-slot="card-header"]');
    expect(textOf(header)).toContain('Export');
    expect(page.root.querySelector('[data-slot="card"]')).not.toBeNull();
  });
});
