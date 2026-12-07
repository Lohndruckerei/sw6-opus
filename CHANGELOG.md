# Changelog LdOpus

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
