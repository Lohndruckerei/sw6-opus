# Changelog LdOpus

## Unreleased

Core ↔ workplace contract: Admin API 0.33.

- Current configuration on card, file, job ticket, checklist and gang form; no silent start with an outdated state.
- View and print the job ticket at every station, with a “CHANGED” box and an “Ordered” block; note when the printed one is outdated.
- Toolbox for moving work on card, file and for all marked cards, also for replacement orders (ND, REKLA) including “Return”.
- Job file at the RIP: “Confirm route and pass on to …” is the main button at the top, “Start” moved to “…”; the instruction for all stations opens on click.
- Fixed wording: “Move” instead of “Reroute” and “Other machine”.

## 0.5.0 – 2026-12-25 (production route)

Core ↔ workplace contract: Admin API 0.31, Ordo contract 1.52. Migration 1796002700. “Move” requires Ordo with contract 1.52 or later.

- Read, preview and save the production route of a work order: machine, settings, sequence, omit or add steps.
- Level per process and station (view, open steps, full route), privileges `ld_opus.route` and `ld_opus.route_all`.
- Instructions for all stations and per step, also on the job ticket.
- Move several steps to other machines; a station with open work cannot be deactivated.
- Report deviations from the order (`opus.order.deviation_changed`) and route changes (`opus.route.changed`).
- Ordo “Move”: same work, warnings, moving into Opus stations, undo, clearing a station.

## 0.4.0 – 2026-12-13 (stations stage 2)

Contract core ↔ workspace: Admin API 0.18.0 (`docs/contract/`, 0.17 and 0.18 additions only). Migration 1796002200.

### Production (core)
- Stations stage 2 (Ordo contract 1.22, 0.18): Opus reports its job steps to Ordo's order path (packing and shipping
  under "shipping") and executes forward, back, move and skip. Ordo holds jobs (`ordo_hold`) and releases them. After an
  artwork request the same job restarts at RIP. Goods-in creates a job. "Report problem" with "hold job" and target
  workspace. Station type `opus.station`.
- A shipment waits for print positions without a job yet, with "Release anyway" (0.17, R-OD-1 a).
- Items without print get a packing-only job when released in Ordo.
- Positions shipped outside Opus close the open job; Opus's own "shipping done" does not count as outside.
- Error messages without "Converted binary string", shipping message with station name.

### Workspace (administration)
- Shared workspace frame with sidebar, counters, notices, dark mode and "view only" (admin design up to 4.0.0).
- Ordo's "Order" side panel in the job file, default filter "Due today" in the queues.
- Ordo link, bulk start and finish, scan job tickets.
- Setup is called "Machines and work steps". Texts use the informal "du".

### Start data
- `zuordnung.py` assigns the test users `test-sp` and `test-lv`; missing users are skipped.

## 0.3.0 – 2026-12-08 (round 32)

Contract core ↔ workspace unchanged: Admin API 0.16.0 (`docs/contract/`).

### Production (core)
- Proba handover 1.8: part, internal name and file mode per print file; a package replaces all previous files as one
  version (migration 1796002100).
- White rules S1a–S1c match only via the print specification, S1d is dropped (o29-1 b).

### Workspace (administration)
- Jump from other workspaces (Ü1): `#/opus?term=<order no>-<pos>` opens the job file for a single hit, otherwise the hit
  list or a notice.
- The job file links to Ordo, Proba and shipping.
- Shipping colour for Deutsche Post (like DHL), unknown carriers neutral. Admin design 1.8.2.

### Tested together (2026-12-08)
- Repeat order N3 via the Mensura configurator and via "Reorder" in the partner portal: the machine of the previous job
  is taken over.
- "Ready for pickup" with partial quantities: Vectura's mail per partial shipment.

## 0.2.0 – 2026-12-07 (round 27)

First versioned release. Contract core ↔ workspace: Admin API 0.16.0 (`docs/contract/`).

### Production (core)
- Data model for stations, processes, setting types, jobs, steps and log (migrations from 1796000000).
- Rule-based routing from the Mensura configuration. Rule conditions on options, order values (N11) and print
  specifications (`printSpec`, contract 0.15). White rules S1a–S1c match via the option or the print specification.
- Status per line item with `opus.*` events for the Flow Builder, linked to Ordo's status catalogue.
- Redirecting and moving jobs with collected field errors (contract 0.8/0.8.1).
- Settings like an earlier order (N3), reorders, reference "like 10042 - 1".
- Numbering scheme, reprint and complaint replacement jobs (contract 0.14/0.14.1).
- Checklist per process (N9), consolidated shipping at "Shipping" (N6a), packing and shipping at one station with
  partial quantities (N6c), adjusting open shipments when pickup, shipping method or delivery address change; reporting
  to Vectura.
- Metrics (permission `ld_opus.metrics`) and employee ↔ station assignment.
- Limited queue considerably faster (indexes, fewer queries).
- Job file log in pages (`logTotal`, `logCursor`, `GET job/{jobId}/log`, contract 0.16).

### Workspace (administration)
- Full-screen workspace with station overview (tiles per process), station view, job file and job ticket.
- Setup: stations, processes, setting types, job kinds, rule editor, simulator, employees.
- Metrics page, redirect dialog, shipping dialog with checklist and quantities per line item.
- Print specifications in row, chip, rule editor and simulator; sample data only in demo mode.
- All dialogs use the design tokens (admin design 1.7.0), job kind tooltip with the correct form, "Load more" in the
  job file log.
