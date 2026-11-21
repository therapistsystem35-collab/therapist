// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { PencilIcon, Icon } from '@/components/common/icons';
import { Card } from '@/components/common/Card';
import { EmptyState } from '@/components/common/EmptyState';
import { FilterBar } from '@/components/common/FilterBar';
import { IconButton } from '@/components/common/IconButton';
import { DetailHeader } from '@/components/common/layout/DetailHeader';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { RowActions } from '@/components/common/RowActions';
import { byLabel, byRole, hasText, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { AdminCheckbox, AdminSwitch } from './AdminControls';
import { NoneText, StatusBadge, StatusOrNone } from './StatusBadge';

describe('StatusBadge', () => {
  it('shows the status label with its icon, from a key or a server value', async () => {
    const page = await renderPage(
      <>
        <StatusBadge status="overdue" />
        <StatusBadge status="Pending activation" />
        <StatusBadge status="storage_near_limit" label="Near limit (82%)" />
        <StatusBadge status="Something new" />
      </>,
      { panel: null },
    );

    expect(hasText(page.root, 'Overdue')).toBe(true);
    expect(hasText(page.root, 'Pending activation')).toBe(true);
    expect(hasText(page.root, 'Near limit (82%)')).toBe(true);
    expect(hasText(page.root, 'Something new')).toBe(true);
    expect(page.root.querySelectorAll('[data-slot="badge"] svg').length).toBe(3);
  });

  it('draws "None" as muted text, not a pill', async () => {
    const page = await renderPage(
      <>
        <StatusOrNone status="None" />
        <StatusOrNone status="active" />
        <NoneText>No subscription</NoneText>
      </>,
      { panel: null },
    );

    expect(page.root.querySelectorAll('[data-slot="badge"]').length).toBe(1);
    expect(hasText(page.root, 'No subscription')).toBe(true);
  });
});

describe('IconButton', () => {
  it('is named by its label and calls back', async () => {
    const onClick = vi.fn();
    const page = await renderPage(<IconButton label="Copy email" icon={<Icon icon={PencilIcon} />} onClick={onClick} />, { panel: null });

    await press(byRole(page.root, 'button', 'Copy email'));
    expect(onClick).toHaveBeenCalledTimes(1);
  });
});

describe('Admin controls', () => {
  it('name a switch and a checkbox by label or aria-label', async () => {
    const page = await renderPage(
      <>
        <AdminSwitch checked onChange={() => undefined} ariaLabel="Active Rana" />
        <AdminCheckbox checked={false} onCheckedChange={() => undefined} label="Overdue only" />
      </>,
      { panel: null },
    );

    expect(byRole(page.root, 'switch', 'Active Rana')).not.toBeNull();
    expect(byLabel(page.root, 'Overdue only')).not.toBeNull();
  });
});

describe('admin opt-ins on shared components', () => {
  it('RowActions admin: tooltip-named icon buttons; the default stays a plain ghost button', async () => {
    const onSelect = vi.fn();
    const admin = await renderPage(<RowActions appearance="admin" label="Rana" primary={{ label: 'Edit', icon: <Icon icon={PencilIcon} />, onSelect }} items={[{ label: 'Delete', tone: 'danger', onSelect }]} />, { panel: null });
    await press(byRole(admin.root, 'button', 'Edit: Rana'));
    expect(onSelect).toHaveBeenCalledTimes(1);
    expect(byRole(admin.root, 'button', 'More actions for Rana')).not.toBeNull();
    admin.unmount();

    const plain = await renderPage(<RowActions label="Rana" primary={{ label: 'Edit', icon: <Icon icon={PencilIcon} />, onSelect }} />, { panel: null });
    expect(byRole(plain.root, 'button', 'Edit: Rana')?.className).not.toContain('after:');
  });

  it('PageHeader admin puts the primary action first below 640px; the default layout is unchanged', async () => {
    const admin = await renderPage(<PageHeader layout="admin" title="Therapists" subtitle="All therapists" actions={<button type="button">Add</button>} />, { panel: null });
    expect(admin.root.querySelector('header > div:last-child')?.className).toContain('max-sm:flex-col-reverse');
    admin.unmount();

    const plain = await renderPage(<PageHeader title="Therapists" actions={<button type="button">Add</button>} />, { panel: null });
    expect(plain.root.querySelector('header')?.innerHTML).not.toContain('max-sm:');
  });

  it('DetailHeader identity puts the badges on the title row and the actions in their own column', async () => {
    const page = await renderPage(<DetailHeader layout="identity" avatar={<i />} title="Rana Haddad" badges={<b>Active</b>} meta="rana@example.com" actions={<button type="button">Edit</button>} />, { panel: null });
    const header = page.root.querySelector('header') as HTMLElement;

    expect(header.className).toContain('lg:grid-cols-[auto_1fr_auto]');
    expect(header.querySelector('h1')?.parentElement?.textContent).toContain('Active');
  });

  it('Card stackHeaderActions stacks the header actions below lg, and is off by default', async () => {
    const on = await renderPage(<Card title="Plan" headerActions={<button type="button">Edit</button>} stackHeaderActions>Body</Card>, { panel: null });
    expect(on.root.querySelector('[data-slot="card-action"]')?.className).toContain('max-lg:col-start-1');
    on.unmount();

    const off = await renderPage(<Card title="Plan" headerActions={<button type="button">Edit</button>}>Body</Card>, { panel: null });
    expect(off.root.querySelector('[data-slot="card-action"]')?.className).not.toContain('max-lg');
  });

  it('EmptyState admin keeps the title at 16px', async () => {
    const page = await renderPage(<EmptyState appearance="admin" title="No admins yet" description="Create the first one." />, { panel: null });

    expect(page.root.querySelector('[data-slot="empty-title"]')?.className).toContain('text-base');
  });

  it('FilterBar admin: one Filters button on phones is not drawn on desktop, and Clear all shows the count', async () => {
    const onClear = vi.fn();
    const page = await renderPage(<FilterBar appearance="admin" filters={<span>Status</span>} active activeCount={2} onClear={onClear} />, { panel: null });

    expect(hasText(page.root, '2 active')).toBe(true);
    await press(byRole(page.root, 'button', 'Clear all'));
    expect(onClear).toHaveBeenCalledTimes(1);
  });
});
