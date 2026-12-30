import { useEffect, useRef, useState } from 'react';
import { IsncsciDiagram, IsncsciLegend, IsncsciLevelBox, IsncsciMapRow } from '@/components/common/casepage/IsncsciParts';
import { Text } from '@/components/common/Text';
import { t } from '@/lib/i18n/t';
import { MAP_COLORS, SENSORY_LEVELS, SIDES, levelLabel, mapColor, type Scores, type Side } from './isncsciModel';

const text = (key: string, replace?: Record<string, string | number>): string => t(`physio.case_isncsci.${key}`, replace);

const DIAGRAM_TAG = 'praxis-isncsci-key-points-diagram';

const LEGEND_KEY: Record<string, string> = {
  '-': 'legend_none',
  '-0': 'legend_one_0',
  '-1': 'legend_one_1',
  '-2': 'legend_one_2',
  '0-0': 'legend_0_0',
  '0-1': 'legend_0_1',
  '0-2': 'legend_0_2',
  '1-2': 'legend_1_2',
  '2-2': 'legend_2_2',
};

/** Levels the diagram paints: C2 to S3 (S4-5 has no area of its own). */
const MAP_LEVELS = SENSORY_LEVELS.filter((level) => level !== 'S4_5');

/** Added into the diagram's shadow root: it fills its frame (the SVG is fixed at 299px), and its areas show they can be clicked. */
const SHADOW_STYLE = ':host{display:block;width:100%}svg{display:block;width:100%;height:auto}[data-level]:not([data-level$="collar-bone"]){cursor:pointer}[data-level]:not([data-level$="collar-bone"]):hover{stroke:currentColor;stroke-width:1.5}';

/**
 * The body map: isncsci-ui's key points diagram, loaded in the browser only (it needs `window`) and coloured live
 * from each level's light touch and pin prick. A click on an area (or on an S4-5 box) picks that level; the score
 * grids work fully without the map.
 */
export function IsncsciBodyMap({ scores, onPick }: { scores: Scores; onPick: (side: Side, level: string) => void }) {
  const host = useRef<HTMLElement | null>(null);
  const [state, setState] = useState<'loading' | 'ready' | 'failed'>('loading');
  const pick = useRef(onPick);
  pick.current = onPick;

  useEffect(() => {
    let live = true;
    import('isncsci-ui').then(
      () => live && setState('ready'),
      () => live && setState('failed'),
    );
    return () => {
      live = false;
    };
  }, []);

  useEffect(() => {
    const element = host.current;
    if (state !== 'ready' || !element) return;
    for (const side of SIDES) {
      for (const level of MAP_LEVELS) {
        element.setAttribute(`${side}-${level.toLowerCase()}`, mapColor(scores[side].light_touch[level], scores[side].pin_prick[level]));
      }
    }
  }, [state, scores]);

  useEffect(() => {
    const element = host.current;
    const svg = element?.shadowRoot?.querySelector('svg');
    if (state !== 'ready' || !element?.shadowRoot || !svg) return undefined;
    if (!element.shadowRoot.querySelector('style[data-isncsci-pick]')) {
      const style = document.createElement('style');
      style.dataset.isncsciPick = '';
      style.textContent = SHADOW_STYLE;
      element.shadowRoot.appendChild(style);
    }
    const onClick = (event: Event) => {
      const target = event.target instanceof Element ? event.target.closest<SVGElement>('[data-level]') : null;
      const level = target?.dataset.level;
      if (!level || level === 'right-collar-bone' || level === 'left-collar-bone') return;
      const [side, name] = level.split('-');
      if ((side === 'right' || side === 'left') && name) pick.current(side, name.toUpperCase());
    };
    svg.addEventListener('click', onClick);
    return () => svg.removeEventListener('click', onClick);
  }, [state]);

  const s45 = (side: Side) => (
    <IsncsciLevelBox
      color={mapColor(scores[side].light_touch.S4_5, scores[side].pin_prick.S4_5)}
      label={text('s45_box', { side: text(side === 'right' ? 'patient_right' : 'patient_left') })}
      onClick={() => onPick(side, 'S4_5')}
    >
      {levelLabel('S4_5')}
    </IsncsciLevelBox>
  );

  return (
    <div className="flex flex-col items-center gap-3">
      <Text size="sm" weight="semibold">{text('body_map')}</Text>
      {state === 'failed' ? (
        <Text size="sm" tone="muted">{text('map_unavailable')}</Text>
      ) : (
        <IsncsciDiagram hostRef={host} tag={DIAGRAM_TAG} label={text('body_map_label')} />
      )}
      <IsncsciMapRow>
        {s45('right')}
        {s45('left')}
      </IsncsciMapRow>
      <Text size="caption" tone="muted">{text('map_hint')}</Text>
      {/* 1-1 shares 0-2's colour: one legend line names both. */}
      <IsncsciLegend
        title={text('legend_title')}
        items={MAP_COLORS.filter((color) => color !== '1-1').map((color) => ({ color, label: text(LEGEND_KEY[color] ?? 'legend_none') }))}
      />
    </div>
  );
}
