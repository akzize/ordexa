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

Public registration is disabled. Create an account with:

```sh
php artisan user:create
```

The command asks for a name, email and password. It never accepts the password as an option, so it stays out of shell history. Accounts created this way count as email-verified.

## Checks

```sh
composer ci:check
```

This runs the frontend formatter and linter, the TypeScript check, Pint, PHPStan and the Pest test suite. CI runs the same command. Use `composer lint` and `npm run check:fix` to apply formatting fixes.

Tests use an in-memory SQLite database. The architecture calls for MySQL in integration tests because SQLite handles JSON and FULLTEXT differently. Add MySQL tests when schema work starts.

## Translations

The interface is in English and French.

- Interface strings live in `lang/en.json` and `lang/fr.json` under dotted keys such as `login.title`. Both files must define the same keys; a test checks this.
- In React, call `const { t } = useTranslation()` and then `t('login.title')`. Placeholders use Laravel's `:name` syntax.
- Server messages (validation, sign-in, password reset) live in `lang/fr/*.php`. A missing French key falls back to English.
- The locale comes from the `locale` cookie, then the browser's `Accept-Language`, then `APP_LOCALE`. The language switcher on the sign-in pages and in Settings › Appearance sets the cookie.

Don't use the `auth.`, `validation.`, `passwords.` or `pagination.` prefixes for JSON keys. Laravel checks JSON keys first, so these would override its own messages.

## Data

Use synthetic data only. Never commit real ANEF data, credentials, client details or secrets.
