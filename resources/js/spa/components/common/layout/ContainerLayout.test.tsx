// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { renderPage } from '@/test/renderPage';
import { ContainerBar, ContainerGrid } from './ContainerLayout';

describe('ContainerLayout', () => {
  it('ContainerGrid steps 1, 2 and 3 columns by the width of its own box', async () => {
    const three = await renderPage(<ContainerGrid columns={3}>x</ContainerGrid>);
    const grid = three.root.querySelector('.\\@container > div')?.className ?? '';
    expect(grid).toContain('grid-cols-1');
    expect(grid).toContain('@[26rem]:grid-cols-2');
    expect(grid).toContain('@[40rem]:grid-cols-3');

    three.unmount();
    const two = await renderPage(<ContainerGrid>x</ContainerGrid>);
    expect(two.root.querySelector('.\\@container > div')?.className).not.toContain('grid-cols-3');
  });

  it('ContainerBar puts actions beside the content from a 34rem box, and omits an empty actions slot', async () => {
    const withActions = await renderPage(<ContainerBar actions={<button type="button">Add</button>}>Title</ContainerBar>);
    expect(withActions.root.querySelector('.\\@container > div')?.className).toContain('@[34rem]:flex-row');
    expect(withActions.root.querySelectorAll('.\\@container > div > div')).toHaveLength(2);

    withActions.unmount();
    const without = await renderPage(<ContainerBar>Title</ContainerBar>);
    expect(without.root.querySelectorAll('.\\@container > div > div')).toHaveLength(1);
  });
});
