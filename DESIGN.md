---
name: DOLE-CARE
description: Civic operational workspace for DOLE Bukidnon TUPAD beneficiary registry, project implementations, and duplicate verification.
colors:
  dole-royal-blue: "#0038a8"
  dole-blue-deep: "#00297a"
  dole-blue-wash: "#eef3fc"
  dole-blue-muted: "#dce5f5"
  dole-steel-blue: "#4b73c9"
  dole-crimson: "#ce1126"
  dole-crimson-wash: "#fdf1f2"
  dole-star-gold: "#fcd116"
  dole-amber-data: "#d99b00"
  dole-gold-ink: "#b47e00"
  dole-gold-wash: "#fef9e2"
  verified-emerald: "#059669"
  verified-emerald-wash: "#ecfdf5"
  workspace-canvas: "#f8f9fb"
  surface-white: "#ffffff"
  surface-secondary: "#f1f3f7"
  surface-muted: "#f3f4f6"
  hairline-border: "#e6e8ec"
  input-border: "#d8dce4"
  ink-primary: "#0f172a"
  ink-secondary: "#1e293b"
  ink-sidebar: "#334155"
  ink-muted: "#64748b"
  ink-subtle: "#94a3b8"
typography:
  display:
    fontFamily: "'Public Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif"
    fontSize: "1.875rem"
    fontWeight: 600
    lineHeight: 1.1
    letterSpacing: "-0.025em"
    fontFeature: "tnum"
  headline:
    fontFamily: "'Public Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif"
    fontSize: "1.625rem"
    fontWeight: 600
    lineHeight: 1.25
    letterSpacing: "-0.025em"
  title:
    fontFamily: "'Public Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif"
    fontSize: "0.9375rem"
    fontWeight: 600
    lineHeight: 1.3
    letterSpacing: "-0.015em"
  body:
    fontFamily: "'Public Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif"
    fontSize: "0.875rem"
    fontWeight: 400
    lineHeight: 1.5
    letterSpacing: "0em"
  label:
    fontFamily: "'Public Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif"
    fontSize: "0.75rem"
    fontWeight: 500
    lineHeight: 1.3
    letterSpacing: "0em"
    fontFeature: "tnum"
rounded:
  xs: "6px"
  sm: "8px"
  md: "12px"
  lg: "16px"
  full: "9999px"
spacing:
  xs: "4px"
  sm: "8px"
  md: "12px"
  lg: "16px"
  xl: "20px"
  2xl: "24px"
  3xl: "32px"
components:
  button-primary:
    backgroundColor: "{colors.dole-royal-blue}"
    textColor: "{colors.surface-white}"
    typography: "{typography.label}"
    rounded: "{rounded.md}"
    padding: "8px 16px"
    height: "36px"
  button-outline:
    backgroundColor: "{colors.surface-white}"
    textColor: "{colors.ink-primary}"
    typography: "{typography.label}"
    rounded: "{rounded.md}"
    padding: "8px 16px"
    height: "36px"
  button-destructive:
    backgroundColor: "{colors.dole-crimson}"
    textColor: "{colors.surface-white}"
    typography: "{typography.label}"
    rounded: "{rounded.md}"
    padding: "8px 16px"
    height: "36px"
  card:
    backgroundColor: "{colors.surface-white}"
    textColor: "{colors.ink-primary}"
    rounded: "{rounded.lg}"
    padding: "20px"
  nav-item-active:
    backgroundColor: "{colors.dole-blue-wash}"
    textColor: "{colors.dole-royal-blue}"
    typography: "{typography.body}"
    rounded: "{rounded.md}"
    padding: "10px 12px"
  tabs-list:
    backgroundColor: "{colors.surface-muted}"
    textColor: "{colors.ink-muted}"
    rounded: "{rounded.md}"
    padding: "4px"
---

# Design System: DOLE-CARE

## Overview
**DOLE-CARE** (*Comprehensive Assistance and Resource Eligibility System*) is the internal operational portal for **DOLE Bukidnon Field Office**. The shipped UI pairs a crisp **pure-white navigation shell** (`#ffffff` 252px collapsible sidebar + `64px` sticky topbar) over a cool `#f8f9fb` canvas, unified by shadcn/ui CSS tokens and React + Recharts analytics anchored directly to the official DOLE logo triad.

## Colors
- **DOLE Royal Blue (`#0038a8`, deep `#00297a`, wash `#eef3fc`, muted `#dce5f5`):** Primary actions (`Import Excel`), active sidebar selection, registration bar series, focus rings, and ongoing project status.
- **DOLE Crimson (`#ce1126`, wash `#fdf1f2`):** Duplicate alerts, high-risk flags (`100%`), pending notification counters, and destructive confirmations.
- **DOLE Star Gold / Amber (`#fcd116`, data `#d99b00`, ink `#b47e00`, wash `#fef9e2`):** Pending validation warnings, upcoming project milestones, archive count pills, and high-risk `85%–99%` duplicate indicators.
- **Verified Emerald (`#059669`, wash `#ecfdf5`):** Completed TUPAD implementations, clear-queue confirmations, and `TUPAD Implementations` KPI icon badge.
- **Neutrals:** Pure white (`#ffffff`) sidebar, topbar, and cards; `#f8f9fb` workspace canvas; `#e6e8ec` `1px` hairlines; `#0f172a` primary ink; `#64748b` muted ink (`>= 4.5:1` contrast).

## Typography
- **Single Family:** `Public Sans` (loaded via Bunny Fonts & Google Fonts, fallback `-apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif`).
- **Tabular Precision:** All KPI counts, match scores, table cells, percentages, and `Asia/Manila` (`PHT`) timestamps enforce `font-variant-numeric: tabular-nums`.
- **Hierarchy:** `30px` Semibold/Bold KPI figures, `26px` Semibold page headline (`<h1>`), `15px` Semibold card titles, `14px` Semibold sidebar navigation items (`20px` icons), `12px` body controls/tables and `text-slate-500` sidebar section headers.

## Layout & Components
- **Shell:** Fixed pure-white left sidebar (`252px` expanded / `76px` collapsed at `lg+`, `44px × 44px` DOLE logo header, clean user profile footer) + sticky `64px` pure-white topbar (panel toggle, `DOLE-CARE / Bukidnon / [Page]` breadcrumb, `Ctrl+K` beneficiary search, pending notification bell, and user role dropdown).
- **Dashboard (`resources/js/dashboard/`):**
  1. Greeting `<h1>` + live `PHT` clock + `Register` & `Import Excel` shadcn `Button` CTAs.
  2. **4 Classic DOLE KPI Cards** (`Total Beneficiaries Registered`, `Total Duplicates Flagged`, `Pending Validation Queue`, `TUPAD Implementations`) with solid color-coded `40px` icon tiles and `4px` left accents.
  3. **2-Column Analytics (`8/4`):** Recharts `ComposedChart` (`Beneficiary Activity` with shadcn segmented `Last 30 days | CY` toggle) + Recharts `PieChart` Donut (`Records by Status` with exact status sum & right/below percentage ledger).
  4. **2-Column Operations (`8/4`):** Vertical milestone **Project Implementations Timeline** (`All / Ongoing / Upcoming / Completed` filters, date/day metadata, and enrollment progress bars) + stacked **Pending Duplicate Queue** and **Recent Activity** cards.
  5. **Bukidnon LGU Analytics:** Full-width shadcn `Tabs` (`Municipal Breakdown` grouped bar chart + flush `Duplication Risk Level` footer, `Duplicate Distribution` donut, and `Recent Registrations` table).
