import type { Plugin } from 'chart.js';

/** Always include both endpoints. Thin interior ticks by their actual horizontal spacing. */
export function spacedTicks(values: number[], width: number, spacing: number): number[] {
  const first = values[0];
  const last = values.at(-1);
  if (first == null || last == null || first === last) return values.slice(0, 1);
  const gap = ((last - first) * spacing) / Math.max(1, width);
  const ticks = [first];
  for (const value of values.slice(1, -1)) {
    if (value - ticks[ticks.length - 1] >= gap && last - value >= gap) ticks.push(value);
  }
  return [...ticks, last];
}

/** Label sparse readings directly. Keep dense plots and coincident readings readable via the shared tooltip. */
export function chartReadings(unit: string, ink: string): Plugin<'line'> {
  return {
    id: 'caseReadings',
    afterDatasetsDraw(chart) {
      const { ctx, chartArea: area } = chart;
      const sets = chart.getSortedVisibleDatasetMetas();
      if (sets.reduce((total, set) => total + set.data.length, 0) > 80) return;
      // Test the text box against the actual straight segments, including steep changes
      // between nearby visits. Null readings break a segment.
      const segments = sets.flatMap((set) =>
        set.data.slice(1).flatMap((end, i) => {
          const start = set.data[i];
          const data = chart.data.datasets[set.index].data;
          if (data[i] == null || data[i + 1] == null || !Number.isFinite(start.y + end.y)) return [];
          return [{ start, end }];
        }),
      );
      const points = sets.flatMap((set) =>
        set.data.flatMap(({ x, y }, index) => {
          const raw = chart.data.datasets[set.index].data[index];
          const value = typeof raw === 'number' ? raw : raw?.y;
          return value != null && Number.isFinite(value) ? [{ x, y, value, below: set.index % 2 === 1 }] : [];
        }),
      );
      const used: { x: number; y: number; radius: number }[] = [];
      ctx.save();
      ctx.font = '600 12px ' + getComputedStyle(chart.canvas).fontFamily;
      ctx.textAlign = 'center';
      ctx.textBaseline = 'middle';
      ctx.fillStyle = ink;
      for (const [index, point] of points.entries()) {
        if (points.slice(0, index).some((p) => p.x === point.x && p.value === point.value)) continue;
        const label = point.value + unit;
        const radius = ctx.measureText(label).width / 2 + 4;
        const x = Math.max(area.left + radius, Math.min(area.right - radius, point.x));
        const peers = points.filter((p) => Math.abs(p.x - point.x) < radius * 2 && p.value !== point.value);
        const below = peers.length ? peers.some((p) => p.y < point.y) : point.below;
        for (const offset of below ? [16, -16] : [-16, 16]) {
          const y = point.y + offset;
          if (y < 8 || y > area.bottom + 16) continue;
          if (points.some((p) => Math.abs(p.x - x) < radius + 4 && Math.abs(p.y - y) < 14)) continue;
          if (used.some((p) => Math.abs(p.x - x) < radius + p.radius && Math.abs(p.y - y) < 16)) continue;
          if (
            segments.some(({ start, end }) => {
              const left = Math.max(start.x, x - radius);
              const right = Math.min(end.x, x + radius);
              if (left > right) return false;
              if (end.x === start.x) return y >= Math.min(start.y, end.y) - 8 && y <= Math.max(start.y, end.y) + 8;
              const slope = (end.y - start.y) / (end.x - start.x);
              const a = start.y + (left - start.x) * slope;
              const b = start.y + (right - start.x) * slope;
              return y >= Math.min(a, b) - 8 && y <= Math.max(a, b) + 8;
            })
          )
            continue;
          ctx.fillText(label, x, y);
          used.push({ x, y, radius });
          break;
        }
      }
      ctx.restore();
    },
  };
}
