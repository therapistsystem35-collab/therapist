/**
 * The assessment dictionary's categories arrive flat, in sibling order (sort order, then name). This builds the tree
 * once: each node with its children, its depth and its file count including every subcategory.
 *
 * Nodes are linked and looked up by the stable `key` / `parent_key`, never by `id`: an `id` is an EncryptedId, a
 * different string on every encoding, so a `parent_id` never equals its parent's `id` and a refetch renews them all.
 */

export type FlatCategory = { key: string; name: string; parent_key: string | null; files_count: number };

export interface CategoryNode<T extends FlatCategory> {
  category: T;
  children: CategoryNode<T>[];
  depth: number;
  /** Files in this category and every category below it. */
  totalFiles: number;
}

export interface CategoryTree<T extends FlatCategory> {
  roots: CategoryNode<T>[];
  /** By `key`. */
  byKey: Map<string, CategoryNode<T>>;
}

/**
 * A row whose parent is missing shows at the top level instead of disappearing. Rows attach in order; one whose
 * parent link would close a loop with the rows already attached starts a top-level branch instead.
 */
export function buildCategoryTree<T extends FlatCategory>(rows: readonly T[]): CategoryTree<T> {
  const byKey = new Map<string, CategoryNode<T>>();
  rows.forEach((category) => byKey.set(category.key, { category, children: [], depth: 0, totalFiles: 0 }));

  const attached = new Map<string, string>();
  const roots: CategoryNode<T>[] = [];
  rows.forEach((category) => {
    const node = byKey.get(category.key)!;
    const parent = category.parent_key === null ? undefined : byKey.get(category.parent_key);
    if (parent === undefined || closesLoop(attached, parent.category.key, category.key)) {
      roots.push(node);
    } else {
      attached.set(category.key, parent.category.key);
      parent.children.push(node);
    }
  });

  const settle = (node: CategoryNode<T>, depth: number): number => {
    node.depth = depth;
    node.totalFiles = node.category.files_count + node.children.reduce((sum, child) => sum + settle(child, depth + 1), 0);
    return node.totalFiles;
  };
  roots.forEach((root) => settle(root, 0));

  return { roots, byKey };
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
  let current = tree.byKey.get(id);
  while (current !== undefined && !seen.has(current.category.key)) {
    seen.add(current.category.key);
    trail.unshift(current.category);
    current = current.category.parent_key === null ? undefined : tree.byKey.get(current.category.parent_key);
  }
  return trail;
}

/** `id` and every category below it. */
export function subtreeIds<T extends FlatCategory>(tree: CategoryTree<T>, id: string): Set<string> {
  const ids = new Set<string>();
  const walk = (node: CategoryNode<T>) => {
    ids.add(node.category.key);
    node.children.forEach(walk);
  };
  const start = tree.byKey.get(id);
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
