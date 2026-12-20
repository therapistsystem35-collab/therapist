import { describe, expect, it } from 'vitest';
import { navGroup, navItem } from '@/test/shell';
import { navRouteKey, splitDeveloperItems } from './nav';

const groups = () => [
  navGroup(null, [navItem('Dashboard', '/admin-dashboard')]),
  navGroup('Business', [navItem('Billing', '/admin-dashboard/billing'), navItem('Whish Pay', '/admin-dashboard/whish-pay'), navItem('Company Expenses', '/admin-dashboard/company-expenses')]),
  navGroup('System', [navItem('Errors', '/admin-dashboard/system-errors'), navItem('Settings', '/admin-dashboard/settings'), navItem('Seeds', '/admin-dashboard/seeds')]),
];

describe('navRouteKey', () => {
  it('is the last path segment', () => {
    expect(navRouteKey('/admin-dashboard/whish-pay')).toBe('whish-pay');
    expect(navRouteKey('/admin-dashboard/seeds/?a=1')).toBe('seeds');
    expect(navRouteKey(null)).toBeNull();
  });
});

describe('splitDeveloperItems', () => {
  it('moves Whish Pay and Seeds by route key, and keeps every other item in place', () => {
    const split = splitDeveloperItems(groups());

    expect(split.developer.map((item) => item.label)).toEqual(['Whish Pay', 'Seeds']);
    expect(split.hostIndex).toBe(2);
    expect(split.groups[1]!.items.map((item) => item.label)).toEqual(['Billing', 'Company Expenses']);
    expect(split.groups[2]!.items.map((item) => item.label)).toEqual(['Errors', 'Settings']);
  });

  it('does not go by the label', () => {
    const renamed = [navGroup('System', [navItem('Payments', '/admin-dashboard/whish-pay'), navItem('Seeds', '/admin-dashboard/billing')])];

    expect(splitDeveloperItems(renamed).developer.map((item) => item.label)).toEqual(['Payments']);
  });

  it('leaves the order alone when there is nothing to move', () => {
    const plain = [navGroup('System', [navItem('Errors', '/admin-dashboard/system-errors')])];

    expect(splitDeveloperItems(plain)).toEqual({ groups: plain, developer: [], hostIndex: -1 });
  });
});
