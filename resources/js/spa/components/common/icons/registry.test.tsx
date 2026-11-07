// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { renderPage } from '@/test/renderPage';
import { Icon, UiIcon } from './Icon';
import { OUTLINE_ICONS, SOLID_ICONS, resolveIcon } from './registry';

describe('resolveIcon', () => {
  it('takes a plain name or the backend heroicon names', () => {
    expect(resolveIcon('bell')).toBe(OUTLINE_ICONS.bell);
    expect(resolveIcon('heroicon-o-users')).toBe(OUTLINE_ICONS.users);
    expect(resolveIcon('heroicon-s-map-pin')).toBe(SOLID_ICONS['map-pin']);
  });

  it('gives null for no name, and the help icon for an unknown one', () => {
    vi.spyOn(console, 'warn').mockImplementation(() => undefined);

    expect(resolveIcon(null)).toBeNull();
    expect(resolveIcon('')).toBeNull();
    expect(resolveIcon('heroicon-o-not-a-real-icon')).toBe(OUTLINE_ICONS['question-mark-circle']);
    expect(resolveIcon('heroicon-s-bell')).toBe(OUTLINE_ICONS['question-mark-circle']);
  });
});

describe('Icon', () => {
  it('hides a decorative icon from screen readers, and names one that carries meaning', async () => {
    const page = await renderPage(
      <>
        <Icon icon={OUTLINE_ICONS.bell} />
        <UiIcon name="trash" label="Deleted" />
      </>,
    );
    const [decorative, meaningful] = Array.from(page.root.querySelectorAll('svg'));

    expect(decorative.getAttribute('aria-hidden')).toBe('true');
    expect(decorative.getAttribute('role')).toBeNull();
    expect(meaningful.getAttribute('role')).toBe('img');
    expect(meaningful.getAttribute('aria-label')).toBe('Deleted');
    expect(meaningful.hasAttribute('aria-hidden')).toBe(false);
  });
});
