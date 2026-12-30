/**
 * The assessment dictionary's categories arrive flat, in sibling order (sort order, then name). This builds the tree
 * once: each node with its children, its depth and its file count including every subcategory.
 */

export type FlatCategory = { id: string; name: string; parent_id: string | null; files_count: number };

export interface CategoryNode<T extends FlatCategory> {
  category: T;
  children: CategoryNode<T>[];
  depth: number;
  /** Files in this category and every category below it. */
  totalFiles: number;
}

export interface CategoryTree<T extends FlatCategory> {
  roots: CategoryNode<T>[];
  byId: Map<string, CategoryNode<T>>;
}

/**
 * A row whose parent is missing shows at the top level instead of disappearing. Rows attach in order; one whose
 * parent link would close a loop with the rows already attached starts a top-level branch instead.
 */
export function buildCategoryTree<T extends FlatCategory>(rows: readonly T[]): CategoryTree<T> {
  const byId = new Map<string, CategoryNode<T>>();
  rows.forEach((category) => byId.set(category.id, { category, children: [], depth: 0, totalFiles: 0 }));

  const attached = new Map<string, string>();
  const roots: CategoryNode<T>[] = [];
  rows.forEach((category) => {
    const node = byId.get(category.id)!;
    const parent = category.parent_id === null ? undefined : byId.get(category.parent_id);
    if (parent === undefined || closesLoop(attached, parent.category.id, category.id)) {
      roots.push(node);
    } else {
      attached.set(category.id, parent.category.id);
      parent.children.push(node);
    }
  });

  const settle = (node: CategoryNode<T>, depth: number): number => {
    node.depth = depth;
    node.totalFiles = node.category.files_count + node.children.reduce((sum, child) => sum + settle(child, depth + 1), 0);
    return node.totalFiles;
  };
  roots.forEach((root) => settle(root, 0));

  return { roots, byId };
}

/** True when walking up the attached links from `from` meets `id` (so hanging `id` under `from` would loop). */
function closesLoop(attached: Map<string, string>, from: string, id: string): boolean {
  const seen = new Set<string>();
  let current: string | undefined = from;
  while (current !== undefined && !seen.has(current)) {
    if (current === id) return true;
    seen.add(current);
    current = attached.get(current);
  }
  return false;
}

/** The categories from the top level down to `id` (empty when unknown). */
export function categoryTrail<T extends FlatCategory>(tree: CategoryTree<T>, id: string): T[] {
  const trail: T[] = [];
  const seen = new Set<string>();
  let current = tree.byId.get(id);
  while (current !== undefined && !seen.has(current.category.id)) {
    seen.add(current.category.id);
    trail.unshift(current.category);
    current = current.category.parent_id === null ? undefined : tree.byId.get(current.category.parent_id);
  }
  return trail;
}

/** `id` and every category below it. */
export function subtreeIds<T extends FlatCategory>(tree: CategoryTree<T>, id: string): Set<string> {
  const ids = new Set<string>();
  const walk = (node: CategoryNode<T>) => {
    ids.add(node.category.id);
    node.children.forEach(walk);
  };
  const start = tree.byId.get(id);
  if (start !== undefined) walk(start);
  return ids;
}

/** Every node, depth first in display order (for a parent picker indented by depth). */
export function flattenTree<T extends FlatCategory>(tree: CategoryTree<T>): CategoryNode<T>[] {
  const out: CategoryNode<T>[] = [];
  const walk = (node: CategoryNode<T>) => {
    out.push(node);
    node.children.forEach(walk);
  };
  tree.roots.forEach(walk);
  return out;
}
