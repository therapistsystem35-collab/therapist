/**
 * The seeded ROM and strength grids, told apart by their row keys. No SurveyJS import, so a page can read a schema
 * without loading the survey chunk.
 */

type SurveyElement = Record<string, unknown> & { type?: string };

/** '°' for the ROM grid, '/5' for the strength grid, null for any other element. */
export function measurementUnit(element?: SurveyElement): '°' | '/5' | null {
  if (element?.type !== 'matrixdropdown' || !Array.isArray(element.rows)) return null;
  const keys = (element.rows as Array<{ value?: unknown } | null>).map((row) => row?.value).join(',');
  if (keys === 'neck,shoulder,elbow,wrist,hip,knee,ankle') return '°';
  if (keys === 'deltoid,bicep,tricep,hamstring,quadricep,gastroc,abd') return '/5';
  return null;
}
