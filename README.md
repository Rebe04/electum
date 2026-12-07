# ELECTUM DATA

**A mobile-first web app to run the field operations of a political campaign in Colombia.**
Campaign teams register supporters from their phones, manage their organization, coordinate electoral witnesses, and on election day collect polling station results (the E-14 form), even without signal.

Each campaign gets its own installation: its own server, domain, database and admin. Data from different campaigns never mixes.

> Spec and development plan (in Spanish): [`doc/`](doc/README.md)

---

## What it does

- **Supporter registry:** quick sign-up from the phone, with ID number normalization and **duplicate detection across leaders**, plus a screen to resolve the duplicates.
- **Roles and scope:** a hierarchy of admin → coordinator → leader, plus witness, pollster and other roles. Each person only sees what's in their scope, and anything outside it is treated as if it didn't exist.
- **Excel/CSV import:** flexible header mapping and a preview of new records, duplicates and errors before saving.
- **Reports:** KPIs, charts and Excel exports.
- **Electoral witnesses:** assignment to polling stations and tables, with coverage per station.
- **Election day:** witnesses send the E-14 form (a photo plus the vote counts) from their phones. Totals are validated, reports **queue offline** and retry when signal comes back, and the campaign sees a live dashboard with alerts.
- **Campaign map:** the department by municipality, and the town by rural areas and neighborhoods, colored by supporters.
- **Internal surveys:** anonymous, offline-capable surveys run by pollsters in the field.
- **Audit and backups:** a full log of user actions and automatic backups.

## Stack

- **Backend:** Laravel 13, PHP 8.3, PostgreSQL
- **Frontend:** Inertia.js, React, TypeScript, Tailwind CSS, shadcn/ui
- **Offline:** service worker and an IndexedDB queue for field work without signal
- **Security and operations:** Content Security Policy, login throttling and lockout, session expiry, Sentry, spatie/laravel-backup
- **Quality:** Pest, Playwright end-to-end tests with accessibility checks (axe), Larastan, Pint, GitHub Actions
- **Deploy:** Laravel Forge on DigitalOcean

## How it's built

This project is a rebuild of an earlier Node.js + SQLite version, and it follows **spec-driven development**:

1. **The spec is the source of truth.** [`doc/02`](doc/02-especificacion-funcional.md) defines every functional requirement (`RF-…`) and business rule (`RN-…`).
2. **Tests come first.** For each requirement I write the Pest tests, implement the backend until they pass, and then build the screen, checking it at 360 px and on desktop.
3. **Every change goes through a PR** that references its requirement. Pint, PHPStan, lint, type checks and the full test suite must pass in CI.

That's **1,200+ tests** and 40+ merged PRs. I build it with Claude Code: [`CLAUDE.md`](CLAUDE.md) holds the project rules, and the spec keeps the generated code tied to real requirements.

## Running it locally

Requirements: PHP 8.3+, Composer, Node.js and PostgreSQL. The full WSL setup is in [`doc/11`](doc/11-entorno-local-wsl.md).

```bash
git clone https://github.com/Rebe04/electum.git
cd electum
composer run setup
composer run dev
```

Run the tests:

```bash
composer run test
npm run e2e   # Playwright end-to-end tests
```

---

Built by [Raúl Esteban Benítez](https://www.linkedin.com/in/estebanbenitez) · Full stack developer from Colombia.
