import { useCallback, useEffect, useMemo, useRef } from 'react';
import {
  Background,
  BackgroundVariant,
  Handle,
  MarkerType,
  Position,
  ReactFlow,
  ReactFlowProvider,
  useReactFlow,
  type Edge,
  type Node,
  type NodeProps,
} from '@xyflow/react';
import '@xyflow/react/dist/base.css';
import { IcfCanvasFrame, IcfContextNode, IcfNodeCard, type IcfNodeLine } from '@/components/common/casepage/IcfParts';
import { RotateCcwIcon, ZoomInIcon, ZoomOutIcon } from '@/components/common/icons';
import { ToolbarIconButton } from '@/components/common/ToolbarIconButton';
import { icfFocusView } from './icfFocus';

/** The six WHO boxes, as the case ICF tab names them (pages/physio/patients/case/icf/icfModel.ts). */
export const ICF_FLOW_BOXES = ['health_condition', 'body', 'activities', 'participation', 'environmental', 'personal'] as const;
export type IcfFlowBox = (typeof ICF_FLOW_BOXES)[number];

/** What a box's node card shows (IcfNodeCard), without its handlers. */
export interface IcfCardView {
  title: string;
  count: string;
  lines: IcfNodeLine[];
  more: string | null;
  empty: string;
  warning: string | null;
  openLabel: string;
}

/** Node size on the canvas (IcfNodeCard and IcfContextNode draw exactly this). */
const CARD = { width: 260, height: 184 };
const CONTEXT = { width: 180, height: 44 };
/** The canvas width the layout spans, for mirroring it under dir="rtl". */
const SPAN = 940;

/** Top-left corner of each node, left to right as the WHO diagram draws it. */
const PLACE: Record<IcfFlowBox | 'context', { x: number; y: number }> = {
  health_condition: { x: 340, y: 0 },
  body: { x: 0, y: 270 },
  activities: { x: 340, y: 270 },
  participation: { x: 680, y: 270 },
  context: { x: 380, y: 530 },
  environmental: { x: 150, y: 640 },
  personal: { x: 530, y: 640 },
};

const ANIMATION_MS = 600;
/** Drawer width from 640px (Drawer size `lg`: sm:max-w-lg). */
const SHEET_WIDTH = 512;

type Side = 't' | 'b' | 'l' | 'r';

type BoxNodeData = { card: IcfCardView; active: boolean };
type ContextNodeData = { label: string };
type BoxNode = Node<BoxNodeData, 'box'>;
type ContextNode = Node<ContextNodeData, 'context'>;

/** Invisible connection points on every side (the chart's lines are fixed: nothing connects by hand). */
function Handles() {
  const sides: [Side, Position][] = [['t', Position.Top], ['b', Position.Bottom], ['l', Position.Left], ['r', Position.Right]];
  return (
    <>
      {sides.map(([side, position]) => (
        <span key={side}>
          <Handle id={`${side}-s`} type="source" position={position} isConnectable={false} className="pointer-events-none opacity-0" />
          <Handle id={`${side}-t`} type="target" position={position} isConnectable={false} className="pointer-events-none opacity-0" />
        </span>
      ))}
    </>
  );
}

function BoxNodeView({ data }: NodeProps<BoxNode>) {
  return (
    <>
      <Handles />
      <IcfNodeCard {...data.card} active={data.active} />
    </>
  );
}

function ContextNodeView({ data }: NodeProps<ContextNode>) {
  return (
    <>
      <Handles />
      <IcfContextNode label={data.label} />
    </>
  );
}

const NODE_TYPES = { box: BoxNodeView, context: ContextNodeView };

const place = (key: IcfFlowBox | 'context', width: number, rtl: boolean) => {
  const { x, y } = PLACE[key];
  return { x: rtl ? SPAN - x - width : x, y };
};

/** The WHO diagram's two-way links. Under dir="rtl" the row reads right to left, so left and right sides swap. */
function buildEdges(rtl: boolean): Edge[] {
  const start: Side = rtl ? 'r' : 'l';
  const end: Side = rtl ? 'l' : 'r';
  const arrow = { type: MarkerType.ArrowClosed, width: 16, height: 16 };
  const link = (id: string, source: string, sourceSide: Side, target: string, targetSide: Side, type: 'straight' | 'smoothstep'): Edge => ({
    id,
    source,
    target,
    sourceHandle: `${sourceSide}-s`,
    targetHandle: `${targetSide}-t`,
    type,
    markerStart: arrow,
    markerEnd: arrow,
    focusable: false,
    selectable: false,
  });

  return [
    link('condition-activities', 'health_condition', 'b', 'activities', 't', 'straight'),
    link('condition-body', 'health_condition', start, 'body', 't', 'smoothstep'),
    link('condition-participation', 'health_condition', end, 'participation', 't', 'smoothstep'),
    link('body-activities', 'body', end, 'activities', start, 'straight'),
    link('activities-participation', 'activities', end, 'participation', start, 'straight'),
    link('context-activities', 'context', 't', 'activities', 'b', 'straight'),
    link('context-body', 'context', start, 'body', 'b', 'smoothstep'),
    link('context-participation', 'context', end, 'participation', 'b', 'smoothstep'),
    link('context-environmental', 'context', 'b', 'environmental', 't', 'smoothstep'),
    link('context-personal', 'context', 'b', 'personal', 't', 'smoothstep'),
  ];
}

const reducedMotion = (): boolean =>
  typeof window !== 'undefined' && typeof window.matchMedia === 'function' && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

/** Resolves after `promise` or `ms`, whichever comes first (an animation may never report back, as in tests). */
const settle = (promise: Promise<unknown> | unknown, ms: number): Promise<void> =>
  new Promise((resolve) => {
    const timer = window.setTimeout(resolve, ms);
    Promise.resolve(promise).finally(() => {
      window.clearTimeout(timer);
      resolve();
    });
  });

export interface IcfFlowProps {
  cards: Record<IcfFlowBox, IcfCardView>;
  /** The box whose editor is open; null zooms back out to the whole chart. */
  active: IcfFlowBox | null;
  /** Called once the canvas has zoomed onto the clicked box. */
  onOpen: (box: IcfFlowBox) => void;
  rtl: boolean;
  labels: { region: string; context: string; zoomIn: string; zoomOut: string; fit: string };
}

function Canvas({ cards, active, onOpen, rtl, labels }: IcfFlowProps) {
  const flow = useReactFlow();
  const frame = useRef<HTMLDivElement>(null);
  const opening = useRef(false);
  const wasActive = useRef<IcfFlowBox | null>(active);

  /** Zooms onto a box so it ends whole, in the part of the canvas left visible beside the sheet (icfFocusView). */
  const focus = useCallback(
    async (box: IcfFlowBox) => {
      const node = flow.getNode(box);
      const element = frame.current;
      if (node === undefined || element === null) return;
      let rect = element.getBoundingClientRect();
      // A canvas mostly scrolled out of view is brought in first, so the zoom has room to land.
      if (rect.top < 0 || rect.bottom > window.innerHeight) {
        element.scrollIntoView({ block: 'nearest' });
        rect = element.getBoundingClientRect();
      }
      const viewport = { width: window.innerWidth, height: window.innerHeight };
      // From 640px the sheet covers the right side (Drawer `lg`); below, it covers everything and nothing is aimed around it.
      const sheet = viewport.width >= 640 ? Math.min(SHEET_WIDTH, viewport.width) : 0;
      const { x, y, zoom } = icfFocusView(
        { x: node.position.x, y: node.position.y, width: node.measured?.width ?? CARD.width, height: node.measured?.height ?? CARD.height },
        rect,
        viewport,
        sheet,
      );
      const duration = reducedMotion() ? 0 : ANIMATION_MS;
      await settle(flow.setCenter(x, y, { zoom, duration }), duration + 150);
    },
    [flow],
  );

  const open = useCallback(
    (box: IcfFlowBox) => {
      if (opening.current) return;
      opening.current = true;
      void focus(box).finally(() => {
        opening.current = false;
        onOpen(box);
      });
    },
    [focus, onOpen],
  );

  // The sheet closed: back out to the whole chart.
  useEffect(() => {
    if (wasActive.current !== null && active === null) {
      void flow.fitView({ padding: 0.12, duration: reducedMotion() ? 0 : 500 });
    }
    wasActive.current = active;
  }, [active, flow]);

  const nodes = useMemo<(BoxNode | ContextNode)[]>(
    () => [
      ...ICF_FLOW_BOXES.map((box): BoxNode => ({
        id: box,
        type: 'box',
        position: place(box, CARD.width, rtl),
        width: CARD.width,
        height: CARD.height,
        draggable: false,
        selectable: false,
        connectable: false,
        data: { card: cards[box], active: active === box },
      })),
      {
        id: 'context',
        type: 'context',
        position: place('context', CONTEXT.width, rtl),
        width: CONTEXT.width,
        height: CONTEXT.height,
        draggable: false,
        selectable: false,
        connectable: false,
        focusable: false,
        data: { label: labels.context },
      },
    ],
    [cards, active, rtl, labels.context],
  );
  const edges = useMemo(() => buildEdges(rtl), [rtl]);

  const toolbar = (
    <>
      <ToolbarIconButton label={labels.zoomIn} icon={ZoomInIcon} onClick={() => void flow.zoomIn({ duration: 200 })} />
      <ToolbarIconButton label={labels.zoomOut} icon={ZoomOutIcon} onClick={() => void flow.zoomOut({ duration: 200 })} />
      <ToolbarIconButton label={labels.fit} icon={RotateCcwIcon} onClick={() => void flow.fitView({ padding: 0.12, duration: 300 })} />
    </>
  );

  return (
    <IcfCanvasFrame label={labels.region} toolbar={toolbar}>
      <div ref={frame} dir="ltr" className="size-full [&_[class*=edge-path]]:stroke-muted-foreground [&_[class*=edge-path]]:stroke-[1.5]">
        <ReactFlow
          nodes={nodes}
          edges={edges}
          nodeTypes={NODE_TYPES}
          // Opening goes through React Flow: a node with no click handler gets pointer-events: none, and real clicks
          // would fall through to the canvas. The card's button (Enter, Space) bubbles its click up to here too.
          onNodeClick={(_event, node) => {
            if ((ICF_FLOW_BOXES as readonly string[]).includes(node.id)) open(node.id as IcfFlowBox);
          }}
          fitView
          fitViewOptions={{ padding: 0.12 }}
          minZoom={0.3}
          maxZoom={2}
          nodesDraggable={false}
          nodesConnectable={false}
          elementsSelectable={false}
          edgesFocusable={false}
          zoomOnScroll={false}
          zoomOnDoubleClick={false}
          panOnScroll={false}
          preventScrolling={false}
          zoomActivationKeyCode={['Meta', 'Control']}
        >
          <Background variant={BackgroundVariant.Dots} gap={22} size={1} />
        </ReactFlow>
      </div>
    </IcfCanvasFrame>
  );
}

/**
 * The case ICF chart as a canvas of connected boxes laid out like the WHO diagram (React Flow). It pans and zooms
 * (buttons, pinch, or Ctrl/⌘ + wheel; plain scrolling still scrolls the page) without moving the boxes. Clicking a
 * box zooms onto it, then `onOpen` opens its editor; when `active` returns to null the canvas zooms back out.
 */
export function IcfFlow(props: IcfFlowProps) {
  return (
    <ReactFlowProvider>
      <Canvas {...props} />
    </ReactFlowProvider>
  );
}
