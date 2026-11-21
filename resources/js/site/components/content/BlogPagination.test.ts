import { describe, expect, it } from 'vitest';
import { paginationElements } from './BlogPagination';

const range = (from: number, to: number) => Array.from({ length: to - from + 1 }, (_, i) => from + i);

describe('paginationElements (Laravel onEachSide(1))', () => {
  it('lists every page below ten', () => {
    expect(paginationElements(3, 9)).toEqual([range(1, 9)]);
  });

  it('opens with six pages near the start', () => {
    expect(paginationElements(2, 20)).toEqual([range(1, 6), '...', [19, 20]]);
    expect(paginationElements(5, 20)).toEqual([range(1, 6), '...', [19, 20]]);
  });

  it('closes with six pages near the end', () => {
    expect(paginationElements(16, 20)).toEqual([[1, 2], '...', range(15, 20)]);
  });

  it('shows the current page with one neighbour each side in the middle', () => {
    expect(paginationElements(10, 20)).toEqual([[1, 2], '...', [9, 10, 11], '...', [19, 20]]);
  });
});
