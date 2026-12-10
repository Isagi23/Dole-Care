/**
 * Editable isometric scene model for the DOLE-CARE Login Page.
 *
 * Combines:
 *  - Standing 3-column Kanban verification board (inspired by Kanban, Duotone)
 *  - Open desk archive box containing upright tabbed Folders & beneficiary sheets
 *  - Flat Beneficiary ID Card on the desk surface
 *  - Security Padlock signifying verified portal access
 *
 * Rebuild SVG anytime via:
 *   node resources/js/illustrations/build-login-scene.mjs
 */

const SKILL_KIT = 'file:///C:/Users/Mark/.gemini/config/plugins/isometric/skills/isometric/kit/dist/index.js';

export async function createLoginSceneModel() {
  const { defineDrawing, box, cbox, prism, textLines } = await import(SKILL_KIT);

  // 1. Kanban Verification Board (back-center-right)
  const W = 6.2;
  const H = 4.4;
  const D = 0.26;
  const Y0 = 0.52;
  const x0 = -2.1;
  const z0 = -1.4;
  const colW = 1.74;
  const colGap = 0.2;
  const colX = (i) => 0.29 + i * (colW + colGap);

  const boardDecals = [];
  for (let i = 0; i < 3; i++) {
    boardDecals.push({
      t: 'rect',
      x: colX(i),
      y: 0.3,
      w: colW,
      h: H - 0.6,
      r: 0.1,
      fill: 'face',
      stroke: 'soft',
    });
    boardDecals.push({
      t: 'bar',
      x: colX(i) + 0.16,
      y: 0.46,
      w: [0.68, 0.54, 0.46][i],
      h: 0.09,
      fill: 'soft',
    });
    boardDecals.push({
      t: 'circle',
      cx: colX(i) + colW - 0.24,
      cy: 0.5,
      r: 0.075,
      fill: 'detail',
      stroke: 'soft',
    });
  }

  const cardH = 0.74;
  const cardW = colW - 0.28;
  const kanbanCard = (c, r, widths, opts = {}) => {
    const top = Y0 + H - 0.82 - r * (cardH + 0.15);
    const decals = [
      ...textLines(0.15, 0.16, cardW - 0.28, widths, 0.17, 0.075, opts.accent ? 'face' : 'soft'),
      {
        t: 'circle',
        cx: cardW - 0.2,
        cy: cardH - 0.18,
        r: 0.085,
        fill: opts.accent ? 'face' : 'detail',
        stroke: 'soft',
      },
      {
        t: 'bar',
        x: 0.15,
        y: cardH - 0.23,
        w: 0.36,
        h: 0.09,
        fill: opts.accent ? 'face' : 'detail',
      },
    ];

    return box([x0 + colX(c) + 0.14, top - cardH, z0 + D], [cardW, cardH, 0.09], {
      id: opts.id,
      r: 0.07,
      axis: 'z',
      role: opts.accent ? 'accent' : 'body',
      group: opts.group,
      decals: { front: decals },
    });
  };

  // 2. Open File Organizer Box holding upright tabbed Folders (front-left)
  const bx = -3.75;
  const bz = 0.25;
  const BW = 2.2;
  const BH = 1.12;
  const BD = 1.82;
  const wt = 0.1;

  const boxParts = [
    // Base floor slab
    box([bx, 0, bz], [BW, wt, BD], { id: 'filebox-floor', role: 'detail' }),
    // Back wall
    box([bx, wt, bz], [BW, BH - wt, wt], { id: 'filebox-back', role: 'body' }),
    // Left wall
    box([bx, wt, bz + wt], [wt, BH - wt, BD - wt * 2], { id: 'filebox-left', role: 'body' }),
    // Right wall
    box([bx + BW - wt, wt, bz + wt], [wt, BH - wt, BD - wt * 2], { id: 'filebox-right', role: 'body' }),
    // Front wall with recessed label plate
    box([bx, wt, bz + BD - wt], [BW, BH * 0.68, wt], {
      id: 'filebox-front',
      role: 'body',
      decals: {
        front: [
          { t: 'rect', x: 0.52, y: 0.22, w: 1.16, h: 0.3, r: 0.05, fill: 'face', stroke: 'soft' },
          { t: 'bar', x: 0.68, y: 0.33, w: 0.84, h: 0.07, fill: 'soft' },
        ],
      },
    }),

    // Folder 1 (back) + sheet
    box([bx + 0.16, wt, bz + 0.18], [1.88, 1.46, 0.07], { id: 'folder1-back', r: 0.04, axis: 'z', role: 'body' }),
    box([bx + 0.26, wt + 1.46, bz + 0.18], [0.66, 0.18, 0.07], { id: 'folder1-tab', r: 0.04, axis: 'z', role: 'body' }),
    box([bx + 0.28, wt + 0.12, bz + 0.29], [1.62, 1.36, 0.04], {
      id: 'folder1-sheet',
      role: 'face',
      decals: { front: textLines(0.18, 0.18, 1.24, [0.95, 0.72, 0.84], 0.18, 0.065) },
    }),

    // Folder 2 (middle) + rising document
    box([bx + 0.16, wt, bz + 0.56], [1.88, 1.36, 0.07], { id: 'folder2-back', r: 0.04, axis: 'z', role: 'detail' }),
    box([bx + 0.82, wt + 1.36, bz + 0.56], [0.64, 0.18, 0.07], { id: 'folder2-tab', r: 0.04, axis: 'z', role: 'detail' }),
    box([bx + 0.28, wt + 0.12, bz + 0.67], [1.62, 1.46, 0.04], {
      id: 'folder2-sheet',
      role: 'face',
      decals: { front: textLines(0.18, 0.18, 1.24, [1, 0.78, 0.62], 0.18, 0.065) },
    }),

    // Folder 3 (front hero folder with open tilted DOLE-blue accent cover — matches Image 3)
    box([bx + 0.16, wt, bz + 0.96], [1.88, 1.3, 0.07], { id: 'folder3-back', r: 0.04, axis: 'z', role: 'body' }),
    box([bx + 1.22, wt + 1.3, bz + 0.96], [0.64, 0.17, 0.07], { id: 'folder3-tab', r: 0.04, axis: 'z', role: 'body' }),
    box([bx + 0.28, wt + 0.12, bz + 1.07], [1.62, 1.22, 0.04], {
      id: 'folder3-sheet',
      role: 'face',
      group: 'sheet',
      decals: { front: textLines(0.18, 0.18, 1.24, [0.9, 0.68], 0.18, 0.065) },
    }),
    box([bx + 0.16, wt + 0.02, bz + 1.2], [1.88, 1.08, 0.08], {
      id: 'folder3-cover',
      r: 0.05,
      axis: 'z',
      role: 'accent',
      group: 'cover',
      rot: [{ axis: 'x', deg: 10, pivot: [bx + 0.16, wt + 0.02, bz + 1.28] }],
    }),
  ];

  // 3. Flat Beneficiary ID Card (desk foreground center-left)
  const idCard = box([-1.1, 0, 1.3], [1.68, 0.08, 1.06], {
    id: 'beneficiary-id-card',
    r: 0.06,
    axis: 'y',
    role: 'face',
    decals: {
      top: [
        { t: 'rect', x: 0.14, y: 0.18, w: 0.44, h: 0.48, r: 0.06, fill: 'detail', stroke: 'soft' },
        { t: 'circle', cx: 0.36, cy: 0.36, r: 0.1, fill: 'face', stroke: 'soft' },
        ...textLines(0.7, 0.22, 0.82, [1, 0.72, 0.86], 0.16, 0.065, 'soft'),
        { t: 'bar', x: 0.14, y: 0.8, w: 1.38, h: 0.09, fill: 'accent' },
      ],
    },
  });

  // 4. Security Padlock (front-right, signifying verified authentication)
  const shackle = [
    [0, 0], [0.15, 0], [0.15, 0.46], [0.19, 0.58], [0.28, 0.65], [0.46, 0.65], [0.55, 0.58], [0.59, 0.46], [0.59, 0],
    [0.74, 0], [0.74, 0.52], [0.68, 0.69], [0.55, 0.79], [0.19, 0.79], [0.06, 0.69], [0, 0.52],
  ];

  const lockParts = [
    box([2.35, 0, 0.6], [1.06, 0.88, 0.56], {
      id: 'security-lock',
      r: 0.11,
      axis: 'z',
      role: 'body',
      decals: {
        front: [
          { t: 'circle', cx: 0.53, cy: 0.35, r: 0.095, fill: 'ink' },
          { t: 'rect', x: 0.495, y: 0.39, w: 0.07, h: 0.2, r: 0.03, fill: 'ink' },
        ],
      },
    }),
    prism([2.51, 0.88, 0.75], shackle, 0.26, {
      id: 'security-shackle',
      axis: 'z',
      role: 'detail',
      group: 'shackle',
    }),
  ];

  return defineDrawing({
    id: 'dole-care-login-scene',
    name: 'DOLE-CARE Verification Board & Folder Archive Box',
    category: 'interface',
    tags: ['login', 'kanban', 'folder', 'box', 'dole', 'verification'],
    kind: 'scene',
    prompt: '/isometric login scene with duotone kanban board and folders inside a desk archive box',
    description:
      'A standing three-column duotone kanban verification board paired with an open desk organizer box holding upright tabbed beneficiary folders, an ID card, and a security padlock.',
    createdAt: '2026-12-11',
    parts: [
      // Kanban feet & legs
      cbox(x0 + 0.85, 0, z0 + D / 2, [0.68, 0.14, 1.5], { id: 'kanban-foot-l', r: 0.1, role: 'detail', only: 'standing' }),
      cbox(x0 + W - 0.85, 0, z0 + D / 2, [0.68, 0.14, 1.5], { id: 'kanban-foot-r', r: 0.1, role: 'detail', only: 'standing' }),
      cbox(x0 + 0.85, 0.14, z0 + D / 2, [0.18, Y0 - 0.14, 0.18], { id: 'kanban-leg-l', role: 'detail', only: 'standing' }),
      cbox(x0 + W - 0.85, 0.14, z0 + D / 2, [0.18, Y0 - 0.14, 0.18], { id: 'kanban-leg-r', role: 'detail', only: 'standing' }),

      // Kanban board frame
      box([x0, Y0, z0], [W, H, D], { id: 'kanban-board', r: 0.16, axis: 'z', decals: { front: boardDecals } }),

      // Column 1 (To Verify)
      kanbanCard(0, 0, [1, 0.7], { id: 'card-0-0' }),
      kanbanCard(0, 1, [0.8, 0.9], { id: 'card-0-1' }),
      kanbanCard(0, 2, [0.9, 0.55], { id: 'card-0-2' }),
      kanbanCard(0, 3, [0.65, 0.8], { id: 'card-0-3' }),

      // Column 2 (In Review — highlighted accent card)
      kanbanCard(1, 0, [0.88, 0.62], { id: 'card-1-0' }),
      kanbanCard(1, 1, [1, 0.72], { accent: true, id: 'card-1-accent', group: 'card' }),

      // Column 3 (Verified)
      kanbanCard(2, 0, [0.75, 0.85], { id: 'card-2-0' }),

      // Marker tray & marker
      box([x0 + 3.35, Y0 + 0.05, z0 + D], [2.25, 0.12, 0.3], { id: 'kanban-tray', role: 'detail' }),
      box([x0 + 3.55, Y0 + 0.17, z0 + D + 0.08], [0.85, 0.1, 0.12], { id: 'kanban-marker', role: 'ink', r: 0.05, axis: 'x' }),

      // Open archive box with folders
      ...boxParts,

      // Foreground ID card & padlock
      idCard,
      ...lockParts,
    ],
    motion: {
      duration: 4.4,
      label: 'a verification card glides to Verified while a beneficiary sheet rises and the padlock unlocks',
      tracks: [
        // Kanban accent card lifts forward, slides to Verified column, and settles
        { group: 'card', t: [0, 0, 0.26], from: 0.05, to: 0.2, ease: 'out' },
        { group: 'card', t: [colW + colGap, 0, 0], from: 0.2, to: 0.68, ease: 'inOut' },
        { group: 'card', t: [0, 0, -0.26], from: 0.68, to: 0.84, ease: 'in' },
        // Archive box folder cover opens slightly and beneficiary document sheet rises
        { group: 'cover', r: { axis: 'x', deg: 4, pivot: [bx + 0.16, wt + 0.02, bz + 1.28] }, from: 0.12, to: 0.55, ease: 'inOut' },
        { group: 'sheet', t: [0, 0.36, 0], from: 0.2, to: 0.65, ease: 'out' },
        // Security padlock shackle lifts smoothly on verification
        { group: 'shackle', t: [0, 0.26, 0], from: 0.52, to: 0.9, ease: 'back' },
      ],
    },
  });
}
