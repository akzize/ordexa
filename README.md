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
6. [Operations](docs/operations.md): scheduler, bounded queue, encrypted backups, restore drill, deployment and audit log
7. [Design system](docs/design-system.md): the Playful Violet palette, type, shape and voice that the UI follows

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

### GitHub and Google sign-in (optional)

1. Register an OAuth app with GitHub or Google. Set its callback URL to `${APP_URL}/auth/github/callback` or `${APP_URL}/auth/google/callback`.
2. Set `GITHUB_CLIENT_ID` and `GITHUB_CLIENT_SECRET`, or the `GOOGLE_*` pair, in `.env`. A provider appears only when both values are set.
3. Sign in with your password and go to Settings › Security › Connected accounts. Connect the provider there; you'll need to confirm your password.

Only connected identities can sign in. A provider identity never creates an account, and a matching email address is not enough to link one.

## Checks

```sh
composer ci:check
```

This runs the frontend formatter and linter, the TypeScript check, the frontend unit tests (`npm run test`), Pint, PHPStan and the Pest test suite. Frontend tests run in Node with the Vitest bundled in Vite+, and live next to the code as `resources/js/**/*.test.ts`. There's no DOM library yet, so they cover logic only. CI runs the same command. Use `composer lint` and `npm run check:fix` to apply formatting fixes.

Tests use an in-memory SQLite database. The architecture calls for MySQL in integration tests because SQLite handles JSON and FULLTEXT differently. Add MySQL tests when schema work starts.

## Translations

The interface is in English and French.

- Interface strings live in `lang/en.json` and `lang/fr.json` under dotted keys such as `login.title`. Both files must define the same keys; a test checks this.
- In React, call `const { t } = useTranslation()` and then `t('login.title')`. Placeholders use Laravel's `:name` syntax.
- Server messages (validation, sign-in, password reset) live in `lang/fr/*.php`. A missing French key falls back to English.
- The locale comes from the `locale` cookie, then the browser's `Accept-Language`, then `APP_LOCALE`. The language switcher on the sign-in pages and in Settings › Appearance sets the cookie.

Don't use the `auth.`, `validation.`, `passwords.` or `pagination.` prefixes for JSON keys. Laravel checks JSON keys first, so these would override its own messages.

## Display preferences

Theme (light, dark or system) and density (comfortable or compact) are set in Settings › Appearance. They're stored in browser cookies, so they apply per device, and the server renders them into `<html>` so the first paint is already correct. Compact density changes Tailwind's `--spacing` variable, which scales every spacing and sizing utility; text size stays the same. The app honours the operating system's reduced-motion setting.

## Data

Use synthetic data only. Never commit real ANEF data, credentials, client details or secrets.
