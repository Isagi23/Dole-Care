---
version: 1
slug: "resources-views-dashboard-blade-php"
primary_target: "resources/views/dashboard.blade.php"
related_targets: ["resources/views/layouts/partials/sidebar.blade.php","resources/views/layouts/partials/topbar.blade.php"]
---

# Surface Brief — Dashboard, Sidebar & Topbar Shell

- **Scope:** `resources/views/dashboard.blade.php`, `resources/views/layouts/app.blade.php`, `resources/views/layouts/partials/sidebar.blade.php`, `resources/views/layouts/partials/topbar.blade.php`, `resources/css/app.css`, `resources/js/dashboard/`
- **Mode:** Operate
- **Audience & Job:** DOLE Bukidnon Admin, Encoder, and Viewer staff opening the portal to monitor TUPAD beneficiary enrollment, active project implementation timelines, pending duplicate flags, and municipal distribution.
- **Primary Actions:** Import Excel / Register Beneficiary, jump to Pending Duplicate Review queue, inspect active TUPAD project timelines, and switch to Municipal Breakdown analytics.

## Direction contract

- **THESIS:** Replace the heavy dark-blue banner and thick left-bordered KPI cards with a calm, high-precision operational command workspace modeled on the pinned Tasker reference — warm-paper sidebar, whisper-quiet breadcrumb topbar with quick search, 4 crisp KPI cards with segmented micro-bars, Recharts activity & status charts, an interactive TUPAD Project Timeline with a live Today marker, and a right-hand Pending Flags + Recent Activity rail — all unified in shadcn/ui tokens tinted from the DOLE logo palette.
- **OWN-WORLD:** Warm-neutral `#F7F7F5` sidebar with pure-white elevated active nav pill and subtle `#0038A8` DOLE Royal Blue accents; crisp `#FFFFFF` shadcn `Card` surfaces on a `#F8F9FB` canvas with `1px solid #E6E8EC` hairlines; DOLE Royal Blue (`#0038A8`) for primary actions & registrations, DOLE Crimson (`#CE1126`) for high-risk duplicates/alerts, DOLE Star Gold (`#D4A000` / `#FCD116`) for pending review/warnings, and Inter tabular numerals throughout.
- **STORY:** Within 3 seconds of login, staff see the exact greeting and PHT timestamp, 4 top-line beneficiary/duplicate/project counts with visual fill density, monthly registration vs. duplicate trend, record status share, active TUPAD project timelines against Today, and actionable pending duplicate flags + recent registrations — with one click into Import Excel, Projects, Duplicate Flags, or the Municipal Breakdown tab.
- **FIRST VIEWPORT:** Fixed warm-neutral left sidebar (logo header, clean grouped navigation, bottom user profile card + collapse toggle), minimal 56px topbar (sidebar toggle, breadcrumb path, `Ctrl+K` quick-search bar, notification bell badge, user avatar dropdown), greeting row with live PHT clock + CY date pill + DOLE Royal Blue primary CTA button, 4 equal shadcn KPI cards with segmented vertical-tick progress bars, and the 2-column Activity Bar+Line chart (2/3) beside the Status Donut chart with right-side percentage ledger (1/3).
- **FORM:** `seed: none (pinned)` — "improve my sidebar, top bar and my dashboard and make the image i provided as reference. also install shadcn/UI and use a components and charts. please use the color palette of my system logo"
- **FINISH:** unreviewed and undocumented is unfinished; this build ends with the finish review, the verdict, DESIGN.md, and every shipping raster carrying its provenance
