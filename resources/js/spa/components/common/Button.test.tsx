// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { byRole, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { Button, ButtonAnchor, ButtonLink } from './Button';
import { Icon, Trash2Icon } from './icons';

describe('Button', () => {
  it('is a plain button that runs its click', async () => {
    const onClick = vi.fn();
    const page = await renderPage(<Button onClick={onClick}>Save</Button>);
    const save = byRole(page.root, 'button', 'Save');

    expect(save?.getAttribute('type')).toBe('button');
    await press(save);
    expect(onClick).toHaveBeenCalledTimes(1);
  });

  it('while busy, is disabled, says so, and shows the busy label', async () => {
    const onClick = vi.fn();
    const page = await renderPage(
      <>
        <Button busy onClick={onClick}>
          Save
        </Button>
        <Button busy busyLabel="Generating…">
          Export PDF
        </Button>
      </>,
    );

    const save = byRole(page.root, 'button', 'Loading…');
    expect(save?.hasAttribute('disabled')).toBe(true);
    expect(save?.getAttribute('aria-busy')).toBe('true');
    expect(byRole(page.root, 'button', 'Generating…')).not.toBeNull();
    expect(byRole(page.root, 'button', 'Save')).toBeNull();

    await press(save);
    expect(onClick).not.toHaveBeenCalled();
  });

  it('names an icon-only button by its children, busy or not', async () => {
    const page = await renderPage(
      <>
        <Button iconOnly icon={<Icon icon={Trash2Icon} />}>
          Delete
        </Button>
        <Button iconOnly busy busyLabel="Deleting…" icon={<Icon icon={Trash2Icon} />}>
          Remove
        </Button>
      </>,
    );

    expect(byRole(page.root, 'button', 'Delete')).not.toBeNull();
    expect(byRole(page.root, 'button', 'Deleting…')).not.toBeNull();
  });
  it('draws every icon-only action the same bare way, whatever the variant', async () => {
    const page = await renderPage(
      <>
        <Button iconOnly variant="secondary" icon={<Icon icon={Trash2Icon} />}>Outlined</Button>
        <Button iconOnly variant="primary" icon={<Icon icon={Trash2Icon} />}>Filled</Button>
        <Button iconOnly variant="ghost" icon={<Icon icon={Trash2Icon} />}>Ghost</Button>
      </>,
    );

    for (const name of ['Outlined', 'Filled', 'Ghost']) {
      const classes = byRole(page.root, 'button', name)?.className.split(/\s+/) ?? [];
      expect(classes).toContain('bg-transparent');
      expect(classes).toContain('border-0');
      expect(classes).toContain('shadow-none');
      expect(classes).toContain('[&_svg]:stroke-[1.5]');
      expect(classes).not.toContain('bg-primary');
      expect(classes).not.toContain('bg-background');
    }
  });
});

describe('ButtonLink and ButtonAnchor', () => {
  it('routes a panel link on the client, and keeps a server link a page load', async () => {
    const page = await renderPage(
      <>
        <ButtonLink to="/physio-dashboard/patients/create">Add patient</ButtonLink>
        <ButtonLink to="/physio-dashboard/exports/abc">Download</ButtonLink>
        <ButtonAnchor href="/register">Start free</ButtonAnchor>
      </>,
      { path: '/physio-dashboard/patients' },
    );

    expect(byRole(page.root, 'link', 'Download')?.getAttribute('href')).toBe('/physio-dashboard/exports/abc');
    expect(byRole(page.root, 'link', 'Start free')?.getAttribute('href')).toBe('/register');

    await press(byRole(page.root, 'link', 'Add patient'));
    expect(page.location().pathname).toBe('/physio-dashboard/patients/create');
  });
  it('keeps the record overflow button a named, boxed icon button', async () => {
    const page = await renderPage(
      <>
        <Button variant="outlined" size="record" iconOnly icon={<Icon icon={Trash2Icon} />}>More actions</Button>
        <Button variant="tinted" size="record">Schedule</Button>
      </>,
    );

    const more = byRole(page.root, 'button', 'More actions');
    expect(more?.querySelector('.sr-only')?.textContent).toBe('More actions');
    expect(more?.className.split(/\s+/)).not.toContain('bg-transparent');
    expect(byRole(page.root, 'button', 'Schedule')).not.toBeNull();
  });
});
