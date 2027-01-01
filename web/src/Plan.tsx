import { useEffect, useRef, useState, type KeyboardEvent } from 'react';
import type { TableShape } from './types';

const WIDTH = 1000;
const HEIGHT = 600;
type Point = [number, number];

export type PlanTable = {
  shape: TableShape;
  tone: string;
  /** Baris kecil di bawah kode meja, misalnya lama duduk. */
  line?: string | undefined;
  /** Jumlah kursi yang terisi. */
  guests?: number;
  alert?: boolean;
  label: string;
  disabled?: boolean;
};

/** Ujung-ujung setiap kursi: melingkar di meja bundar, di dua sisi panjang pada meja persegi. */
function chairs({ shape, seats, x, y, width, height }: TableShape): [Point, Point][] {
  const gap = 17;
  const half = 13;
  if (shape === 'round') {
    return Array.from({ length: seats }, (_, index) => {
      const angle = (index / seats) * 2 * Math.PI - Math.PI / 4;
      const [cos, sin] = [Math.cos(angle), Math.sin(angle)];
      const radius = width / 2 + gap;
      return [[x + cos * radius - sin * half, y + sin * radius + cos * half], [x + cos * radius + sin * half, y + sin * radius - cos * half]];
    });
  }
  if (seats === 2) {
    return [-1, 1].map((side) => [[x + side * (width / 2 + gap), y - half], [x + side * (width / 2 + gap), y + half]]);
  }
  const perSide = seats / 2;
  return Array.from({ length: seats }, (_, index) => {
    const column = Math.floor(index / 2);
    const center = x - width / 2 + (width * (column + 0.5)) / perSide;
    const edge = y + (index % 2 ? 1 : -1) * (height / 2 + gap);
    return [[center - half, edge], [center + half, edge]];
  });
}

/** Denah meja. Di layar sempit denahnya diputar 90 derajat supaya tulisan tetap terbaca. */
export function Plan({ tables, links = [], selected, onSelect, label }: {
  tables: PlanTable[]; links?: { from: TableShape; to: TableShape; tone: string }[];
  selected?: number | null; onSelect?: (id: number) => void; label: string;
}) {
  const ref = useRef<HTMLDivElement>(null);
  const [portrait, setPortrait] = useState(() => window.innerWidth < 640);
  useEffect(() => {
    const observer = new ResizeObserver(([entry]) => setPortrait((entry?.contentRect.width ?? WIDTH) < 600));
    if (ref.current) observer.observe(ref.current);
    return () => observer.disconnect();
  }, []);

  const at = ([x, y]: Point): Point => (portrait ? [HEIGHT - y, x] : [x, y]);
  const areas = [...new Set(tables.map((table) => table.shape.area))].map((area) => {
    const shapes = tables.map((table) => table.shape).filter((shape) => shape.area === area);
    const left = Math.min(...shapes.map((shape) => shape.x - shape.width / 2)) - 42;
    const right = Math.max(...shapes.map((shape) => shape.x + shape.width / 2)) + 42;
    const top = Math.min(...shapes.map((shape) => shape.y - shape.height / 2)) - 42;
    const bottom = Math.max(...shapes.map((shape) => shape.y + shape.height / 2)) + 42;
    const corners = [at([left, top]), at([right, bottom])] as const;
    return {
      area,
      x: Math.min(corners[0][0], corners[1][0]), y: Math.min(corners[0][1], corners[1][1]),
      width: Math.abs(corners[0][0] - corners[1][0]), height: Math.abs(corners[0][1] - corners[1][1]),
    };
  });

  return (
    <div ref={ref} className="plan">
      <svg viewBox={portrait ? `0 0 ${HEIGHT} ${WIDTH}` : `0 0 ${WIDTH} ${HEIGHT}`} role="group" aria-label={label}>
        {areas.map(({ area, ...box }) => <rect key={area} {...box} rx="14" className="plan-area"><title>{area}</title></rect>)}
        {links.map(({ from, to, tone }) => {
          const [[x1, y1], [x2, y2]] = [at([from.x, from.y]), at([to.x, to.y])];
          return <line key={`${from.id}-${to.id}`} x1={x1} y1={y1} x2={x2} y2={y2} className={`plan-link tone-${tone}`} />;
        })}
        {tables.map(({ shape, tone, line, guests = 0, alert, label: name, disabled }) => {
          const [x, y] = at([shape.x, shape.y]);
          const [width, height] = portrait ? [shape.height, shape.width] : [shape.width, shape.height];
          const choose = () => { if (!disabled) onSelect?.(shape.id); };
          const interactive = onSelect && {
            role: 'button', tabIndex: disabled ? -1 : 0, 'aria-disabled': disabled, 'aria-pressed': selected === shape.id, onClick: choose,
            onKeyDown: (event: KeyboardEvent) => { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); choose(); } },
          };
          return (
            <g key={shape.id} className={`plan-table tone-${tone}${disabled ? ' is-off' : ''}${selected === shape.id ? ' is-selected' : ''}`} aria-label={name} {...interactive}>
              {chairs(shape).map(([start, end], index) => {
                const [[x1, y1], [x2, y2]] = [at(start), at(end)];
                return <line key={index} x1={x1} y1={y1} x2={x2} y2={y2} className={index < guests ? 'chair is-taken' : 'chair'} />;
              })}
              <rect x={x - width / 2} y={y - height / 2} width={width} height={height} rx={shape.shape === 'round' ? width / 2 : 12} className="top" />
              <text x={x} y={line ? y - 3 : y + 9} className="code">{shape.code}</text>
              {line && <text x={x} y={y + 21} className="line">{line}</text>}
              {alert && <g className="alert"><circle cx={x + width / 2 - 6} cy={y - height / 2 + 6} r="15" /><text x={x + width / 2 - 6} y={y - height / 2 + 13}>!</text></g>}
            </g>
          );
        })}
      </svg>
    </div>
  );
}
