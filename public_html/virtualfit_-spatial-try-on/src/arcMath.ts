export interface GarmentItem {
  n: string;
  p: number;
  g: [number, number];
  m: number;
  c: [string, string][];
}

export const ITEMS: GarmentItem[] = [
  {n:"Hi-Vis Safety Vest", p:38,  g:[1.14,3.06],  m:.37,   c:[["Safety Yellow","#d9f224"],["Hi-Vis Orange","#ff6a1a"],["Lime / Navy","#b8d42b"],["Charcoal","#2b2d30"]]},
  {n:"FR Work Jacket",     p:145, g:[49.7,1.39],  m:25.0,  c:[["Navy","#1f304d"],["Charcoal","#373a3f"],["Khaki","#c3b393"],["Royal Blue","#28559a"]]},
  {n:"Hazard Rain Parka",  p:125, g:[98.2,3.33],  m:49.86, c:[["Safety Orange","#f26419"],["Safety Yellow","#e6c21a"],["Navy","#1f304d"],["Slate","#2b2d30"]]},
  {n:"Welding Jacket",     p:160, g:[1.14,93.3],  m:74.77, c:[["Russet Tan","#8f4c28"],["Saddle","#b06b3c"],["Charcoal","#363638"],["Espresso","#4a2e1e"]]},
  {n:"Hazmat Coverall",    p:85,  g:[49.7,95.3],  m:99.35, c:[["Hazard Yellow","#f2d629"],["Cobalt","#2d5aa8"],["Signal Orange","#f26419"],["Clean Grey","#9ba0a6"]]},
];

export const DESKTOP_XS = [0, 0.215, 0.345, 0.432, 0.49, 0.52];
export const PHONE_XS = [0, 0.36, 0.5, 0.56, 0.6, 0.62];

export function mod(n: number, m: number): number {
  return ((n % m) + m) % m;
}

export function getXsTable(width: number, isPhone: boolean): number[] {
  const ratios = isPhone ? PHONE_XS : DESKTOP_XS;
  return ratios.map((r) => r * width);
}

export function xAt(a: number, xs: number[]): number {
  const idx = Math.floor(a);
  if (idx >= xs.length - 1) return xs[xs.length - 1];
  const frac = a - idx;
  return xs[idx] + (xs[idx + 1] - xs[idx]) * frac;
}

export function computeCardMetrics(params: {
  cardIndex: number;
  pos: number;
  width: number;
  height: number;
  isPhone: boolean;
  ie: number;
  t: number;
  seed: number;
  sx: number;
  sy: number;
  reducedMotion: boolean;
}) {
  const { cardIndex, pos, width, height, isPhone, ie, t, seed, sx, sy, reducedMotion } = params;
  const xs = getXsTable(width, isPhone);
  const u = mod(cardIndex - pos + 5, 10) - 5;
  const a = Math.abs(u);
  const sg = Math.sign(u);

  const x = sg * xAt(a, xs) * ie;
  let s: number;
  let z: number;
  let ry: number;
  let op: number;
  let blur = 0;

  if (a < 1) {
    s = 0.55 + 0.45 * a;
    z = -260 * (1 - a);
    op = a;
    ry = -sg * 16 * a;
  } else {
    s = 1 / (1 + 0.3 * Math.pow(a - 1, 1.15));
    z = -110 * (a - 1) || 0;
    ry = -sg * (16 + 9 * Math.min(2, a - 1));
    blur = Math.max(0, a - 1.6) * 2.4;
    op = a > 3.4 ? Math.max(0, 1 - (a - 3.4) / 0.8) : 1;
  }

  const bob = reducedMotion ? 0 : Math.sin(t * 1.1 + seed) * height * 0.006 * Math.min(1, a);
  const y = bob - (1 - s) * height * 0.04;
  ry += sx * 10;
  const rx = -sy * 6;
  const scale = s * (0.6 + 0.4 * ie);
  const opacity = op * ie;
  const zIndex = a < 1 ? 1 : Math.round(100 - 10 * a);

  return {
    u,
    a,
    sg,
    x,
    y,
    z,
    ry,
    rx,
    s,
    scale,
    blur,
    opacity,
    zIndex,
    visible: opacity >= 0.01,
  };
}

export function resolveClickTarget(cardIndex: number, pos: number): number {
  const u = mod(cardIndex - pos + 5, 10) - 5;
  return Math.round(pos + u);
}

export function getSettledItemIndex(target: number, pos: number, dragging: boolean): number | null {
  if (dragging) return null;
  if (Math.abs(target - pos) >= 0.02) return null;
  return mod(Math.round(target), 5);
}
