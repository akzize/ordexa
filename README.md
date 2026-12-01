# Ordexa

Ordexa is a working name. It's a self-hostable developer workspace for project tracking, documentation, time tracking and manually written reports. It is a single Laravel app with an Inertia React frontend. The product name and open-source license haven't been chosen yet.

The repository currently holds the Laravel React starter kit and the planning documents. No product features are implemented yet.

## Documents

Read these in order before writing code:

1. [PRD](docs/PRD.pdf): product scope and boundaries
2. [Architecture](docs/architecture.md): application structure and implementation rules
3. [Database](docs/database.md): proposed relational schema
4. [Backlog](docs/backlog.csv) and [roadmap](docs/roadmap.md): delivery order and acceptance criteria
5. [Runtime proof](docs/runtime-proof.md): verified local results and pending host checks

A local `AGENTS.md` lists the rules for coding agents. Git ignores it.

## Requirements

- PHP 8.4.1 or later, required by the locked dependencies
- Composer 2
- Node 24 and npm

The target host's PHP and MySQL versions haven't been verified yet (backlog item F01).

## Local setup

```sh
composer setup
composer dev
```

`composer setup` installs dependencies, creates `.env` from `.env.example`, generates the application key, runs migrations and builds the frontend. The default local database is SQLite.

## Checks

```sh
composer ci:check
```

This runs the frontend formatter and linter, the TypeScript check, Pint, PHPStan and the Pest test suite. CI runs the same command. Use `composer lint` and `npm run check:fix` to apply formatting fixes.

Tests use an in-memory SQLite database. The architecture calls for MySQL in integration tests because SQLite handles JSON and FULLTEXT differently. Add MySQL tests when schema work starts.

## Data

Use synthetic data only. Never commit real ANEF data, credentials, client details or secrets.
