import { describe, expect, it } from 'vitest';
import { buildCategoryTree, categoryTrail, flattenTree, subtreeIds, type FlatCategory } from './categoryTree';

const row = (key: string, parent: string | null, files = 0): FlatCategory => ({ key, name: key.toUpperCase(), parent_key: parent, files_count: files });

const ROWS = [row('neuro', null, 1), row('spine', 'neuro', 2), row('asia', 'spine', 3), row('ortho', null), row('knee', 'ortho', 4)];

describe('buildCategoryTree', () => {
  it('nests children under their parents in the order given, with depth and total files', () => {
    const tree = buildCategoryTree(ROWS);

    expect(tree.roots.map((node) => node.category.key)).toEqual(['neuro', 'ortho']);
    expect(tree.byKey.get('neuro')!.children.map((node) => node.category.key)).toEqual(['spine']);
    expect(tree.byKey.get('asia')!.depth).toBe(2);
    expect(tree.byKey.get('neuro')!.totalFiles).toBe(6);
    expect(tree.byKey.get('spine')!.totalFiles).toBe(5);
    expect(tree.byKey.get('ortho')!.totalFiles).toBe(4);
  });

  it('shows a row with a missing parent, or one caught in a loop, at the top level', () => {
    const tree = buildCategoryTree([row('lost', 'gone'), row('a', 'b'), row('b', 'a')]);

    expect(tree.roots.map((node) => node.category.key)).toEqual(['lost', 'b']);
    expect(tree.byKey.get('b')!.children.map((node) => node.category.key)).toEqual(['a']);
  });
});

describe('category helpers', () => {
  const tree = buildCategoryTree(ROWS);

  it('gives the trail from the top level down', () => {
    expect(categoryTrail(tree, 'asia').map((category) => category.key)).toEqual(['neuro', 'spine', 'asia']);
    expect(categoryTrail(tree, 'missing')).toEqual([]);
  });

  it('gives a category and everything below it', () => {
    expect([...subtreeIds(tree, 'neuro')].sort()).toEqual(['asia', 'neuro', 'spine']);
    expect([...subtreeIds(tree, 'knee')]).toEqual(['knee']);
  });

  it('flattens depth first in display order', () => {
    expect(flattenTree(tree).map((node) => node.category.key)).toEqual(['neuro', 'spine', 'asia', 'ortho', 'knee']);
  });
});
