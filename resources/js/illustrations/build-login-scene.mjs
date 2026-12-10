import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { createLoginSceneModel } from './login-scene.model.mjs';

const SKILL_KIT = 'file:///C:/Users/Mark/.gemini/config/plugins/isometric/skills/isometric/kit/dist/index.js';
const __dirname = path.dirname(fileURLToPath(import.meta.url));
const projectRoot = path.resolve(__dirname, '../../..');

const { render } = await import(SKILL_KIT);
const model = await createLoginSceneModel();

// Duotone style anchored to DOLE-CARE Royal Blue (#0038A8)
const options = {
  style: 'duotone',
  theme: 'light',
  weight: 1.0,
  id: 'dole-iso-login',
  tokens: {
    bg: '#F8F9FB',
    ink: '#0F172A',
    face: '#FFFFFF',
    plinth: '#EEF3FC',
    accent: '#0038A8',
  },
};

const FRAMES = 24;
const dur = model.motion?.duration ?? 4.6;
const id = options.id;

// Compute union viewBox across rest + all animation frames so moving parts never clip
let minX = Infinity;
let minY = Infinity;
let maxX = -Infinity;
let maxY = -Infinity;

const renderedFrames = [];
for (let i = 0; i < FRAMES; i++) {
  const phase = i / FRAMES;
  const fr = render(model, { ...options, phase });
  if (fr.audit.cycles > 0) {
    throw new Error(`Depth order cycle detected at frame ${i} (phase ${phase}): ${fr.audit.cycles}`);
  }
  const [vx, vy, vw, vh] = fr.viewBox;
  minX = Math.min(minX, vx);
  minY = Math.min(minY, vy);
  maxX = Math.max(maxX, vx + vw);
  maxY = Math.max(maxY, vy + vh);
  renderedFrames.push(fr);
}

const pad = 4;
const unionViewBox = [
  +(minX - pad).toFixed(2),
  +(minY - pad).toFixed(2),
  +(maxX - minX + pad * 2).toFixed(2),
  +(maxY - minY + pad * 2).toFixed(2),
];

const css = [
  `#${id} path,#${id} circle{vector-effect:non-scaling-stroke;stroke-linejoin:round;stroke-linecap:round}`,
  `#${id} .s{stroke-width:0.9px}#${id} .o{stroke-width:1px}#${id} .d{stroke-width:0.75px}`,
  `#${id} .iso-f{visibility:hidden}#${id} .iso-f0{visibility:visible}`,
  `@keyframes ${id}-play{0%{visibility:visible}${(100 / FRAMES).toFixed(3)}%{visibility:hidden}100%{visibility:hidden}}`,
  `#${id} .iso-f{animation:${id}-play ${dur}s step-end infinite}`,
  Array.from({ length: FRAMES }, (_, i) => `#${id} .iso-f${i}{animation-delay:-${(dur - (dur * i) / FRAMES).toFixed(3)}s}`).join(''),
  `@media (prefers-reduced-motion: reduce){#${id} .iso-f{animation:none!important;visibility:hidden}#${id} .iso-f0{visibility:visible}}`,
].join('');

const framesMarkup = renderedFrames
  .map((fr, i) => `<g class="iso-f iso-f${i}">${fr.body}</g>`)
  .join('\n  ');

// Standalone SVG (accessible via role="img" + aria-label, without native <title> hover tooltip)
const buildSvg = (extraClasses = '') => {
  const classAttr = extraClasses ? ` class="${extraClasses}"` : '';
  return [
    `<svg xmlns="http://www.w3.org/2000/svg" id="${id}"${classAttr} viewBox="${unionViewBox.join(' ')}" role="img" aria-label="DOLE-CARE verification board, archive folder box, ID card, and padlock">`,
    `  <style>${css}</style>`,
    `  ${framesMarkup}`,
    `</svg>`,
    '',
  ].join('\n');
};

const outSvgPath = path.join(projectRoot, 'public/images/dole-login-isometric.svg');
fs.mkdirSync(path.dirname(outSvgPath), { recursive: true });
fs.writeFileSync(outSvgPath, buildSvg(), 'utf8');

const bladePartialPath = path.join(projectRoot, 'resources/views/auth/partials/login-isometric.blade.php');
fs.mkdirSync(path.dirname(bladePartialPath), { recursive: true });
fs.writeFileSync(
  bladePartialPath,
  buildSvg('h-auto w-full max-w-[600px] select-none drop-shadow-[0_18px_36px_rgba(0,56,168,0.07)]'),
  'utf8'
);

console.log(`Audit passed across all ${FRAMES} frames (0 cycles). Union viewBox:`, unionViewBox);
console.log('Wrote:', outSvgPath);
console.log('Wrote:', bladePartialPath);
