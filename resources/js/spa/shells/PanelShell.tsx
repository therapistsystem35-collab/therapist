import type { ComponentType } from 'react';
import type { Panel } from '../lib/spaConfig';

/**
 * The chrome of the panel this document serves. A document is one panel (documentHost.ts reloads when a route
 * leaves it), so only that panel's shell is downloaded. main.tsx calls preloadPanelShell() next to the
 * translation groups, so the shell chunk loads in parallel with them and is ready before the first render.
 */
const loaders: Record<Panel, () => Promise<ComponentType>> = {
  admin: async () => (await import('./AdminShell')).AdminShell,
  physio: async () => (await import('./PhysioShell')).PhysioShell,
  patient: async () => (await import('./PatientShell')).PatientShell,
};

const loaded: Partial<Record<Panel, ComponentType>> = {};

export async function preloadPanelShell(panel: Panel | null): Promise<void> {
  if (panel !== null && loaded[panel] === undefined) {
    loaded[panel] = await loaders[panel]();
  }
}

/** Renders the shell once preloaded. A route of another panel never renders here: the document reloads first. */
export function PanelShell({ panel }: { panel: Panel }) {
  const Shell = loaded[panel];

  return Shell === undefined ? null : <Shell />;
}
