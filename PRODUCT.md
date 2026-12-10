# PRODUCT.md — DOLE-CARE

## Product
**DOLE-CARE** (*Comprehensive Assistance and Resource Eligibility System*) is an internal operational web application for the **Department of Labor and Employment (DOLE) — Bukidnon Field Office**. It manages TUPAD (and optional multi-program) beneficiary masterlists, project implementations, Excel/CSV annex imports, hybrid fuzzy/phonetic duplicate detection, household co-availment verification, audit trails, and official exports.

## Users & Roles
- **Admin:** Full system visibility, user account management, audit trail oversight, duplicate flag resolution, project/beneficiary administration, and system settings.
- **Encoder:** Registers beneficiaries, imports official TUPAD Annex D Excel/CSV files, manages project implementations, and reviews/resolves duplicate flags.
- **Viewer:** Read-only access to the dashboard, beneficiary masterlist, projects, participation history, and reports.

## Usage Scene & Surface Mode
- **Primary mode:** **Operate** — daily office workstations in well-lit government offices across Bukidnon, handling hundreds to thousands of beneficiary records per cycle.
- **Priorities:** High scanability, trustworthy tabular numbers (`tabular-nums`), clear status differentiation (Clean / Pending Duplicate / Confirmed / Resolved), fast navigation between Projects, Beneficiaries, Imports, and Duplicate Flags, and zero decorative clutter.

## Brand Identity & Palette Anchor
Anchored directly on the official DOLE Bukidnon triangle emblem (`public/logo dole.png`):
- **DOLE Royal Blue (`#0038A8`):** Primary actions, active navigation focus, and primary data series.
- **DOLE Crimson Red (`#CE1126`):** Duplicate alerts, high-risk flags, and destructive confirmations.
- **DOLE Star Gold (`#D4A000` / `#FCD116`):** Pending review warnings, medium-confidence indicators, and highlight badges.
- **Warm Neutral Shell (`#F7F7F5` sidebar, `#F8F9FB` canvas, `#FFFFFF` cards, `#E6E8EC` borders):** Restrained high-craft operational canvas inspired by clean modern task-management workspaces.

## Platform & Technical Constraints
- **Stack:** Laravel 13, PHP 8.5, Blade templates, Tailwind CSS v4 (`@tailwindcss/vite`), Alpine.js, and React 19 + shadcn/ui + Recharts island for the Dashboard & interactive analytics.
- **Timezone:** `Asia/Manila` (`PHT / UTC+8`) across Dashboard and Audit Trail.
- **Must preserve:** All existing Laravel routes, Spatie role gates (`Admin`, `Encoder`, `Viewer`), TUPAD-only mode filtering, live PHT clock, global HTML5 confirmation dialogs, and 142+ passing Pest tests.
