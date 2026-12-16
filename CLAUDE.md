# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

**Floor Manager** — a custom CRM and job management system for RM Flooring (internal staff only). It replaces paper job folders, centralizing all job-related materials, communication, estimates, sales, and financials in one place per job.

## Environment

**Live server**: `/var/www/myapp` on `rmserver2admin@rmserver2`
**Database**: MariaDB, database name `fm_laravel`

**Request timeouts (live)**: nginx (`/etc/nginx/sites-available/fm.rmflooring.ca`, outside this repo) sets `fastcgi_read_timeout 300s`, raised from the 60s default on 2026-12-16 because big mobile photo batches (43 photos, ~76s with thumbnails) returned HTTP 504 although every photo saved. PHP-FPM `max_execution_time` is still 60s (CPU time only), so very large batches can still be cut off: the mobile photo uploaders send every file in one request, and splitting them into small batches is the real fix.

## Architecture

### Route Structure & Middleware

There are two protected route areas with different access levels:

| Prefix | Middleware | Purpose |
|--------|-----------|---------|
| `/admin` | `admin` | True system administration (users, roles, settings, accounting) |
| `/pages` | `auth + verified` + per-route `permission:` | Staff workflows (opportunities, estimates, sales) |

The `admin` middleware (`app/Http/Middleware/AdminMiddleware.php`) is for superusers only. Operational management routes use `role_or_permission:admin|view X`.

### Job Lifecycle

The same `Job` entity transitions through states — **never create separate records for each stage**:

```
Opportunity → RFM → Estimate (pending) → Sale → Invoice
```

State transitions are permission-gated (see `project_context.md` section 3 for details).

### Estimate / Sale Data Model

Both `Estimate` and `Sale` follow the same hierarchical structure:

```
Estimate / Sale
  └── Rooms (ordered by sort_order)
        └── Items (material | labour | freight rows)
```

- `app/Models/Estimate.php` → `EstimateRoom` → `EstimateItem`
- `app/Models/Sale.php` → `SaleRoom` → `SaleItem`
- **Never flatten this room structure** unless explicitly instructed
- Sales are created by converting an Estimate (`EstimateController::convertToSale`)
- `Sale.sale_number` is auto-generated on create in `YYYY-0001` format

### Profits Page

Rules for the shared estimate/sale profits page live in `resources/views/pages/profits/CLAUDE.md` (loaded when working there) and `Context/context_profits_page.md`.

### Frontend Notes

- Vite HMR is configured for LAN access on `192.168.1.80:5173`
- Alpine.js and Bootstrap 5 are both in use (Bootstrap for modals/components, Tailwind for layout/utility)
- Feature-specific JavaScript is often written inline at the bottom of Blade files, not in `app.js`
- Tailwind dynamic classes are unreliable for JS-driven state — use inline styles instead

### Permissions

Defined via Spatie `laravel-permission`. Key permissions include: `create estimates`, `view estimates`, `edit estimates`, `connect microsoft calendar`. The `admin` role bypasses most permission checks via the `role_or_permission:admin|X` middleware.

## Key Files Reference

| What | Where |
|------|-------|
| Project context | `project_context.md` (business rules & workflow) |
| Profits page context | `Context/context_profits_page.md` |
| AI Agent System context | `Context/context_agent_system.md` (build/handoff), `fm-agent-context.md` (original spec) |
