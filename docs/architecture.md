# Architecture and implementation rules

## Shape

Single Laravel app. `app/Modules/<Domain>/{Models,Actions,Policies,Http,Jobs}` as needed; `resources/js/{pages,features,components,layouts,stores,lib}`; `routes/web.php`, `database/migrations`, `tests/Feature`, `tests/Unit`, `lang/en`, `lang/fr`. Keep Laravel conventions; no package framework required. Domains: Identity, Workspace, Project, WorkItem, Content, Report, Time, Journal, Activity, Search, Notification, Integration, Meeting, Freelance. Actions own transactions and invariants; controllers validate/authorize and return Inertia responses. Use server sessions/CSRF; social login via verified OAuth flow, do not auto-link solely on unverified email.

## Data and rendering

Inertia props/forms for navigation and mutations; TanStack Query only for independent asynchronous JSON endpoints (search/inbox/timer sync); Zustand for ephemeral UI, not authoritative records. JSON editor content with schema version, extracted plain text and optimistic revision. One content rendering pipeline for documents and reports; sanitize HTML, validate block schemas and embed URLs, prevent server PDF renderer fetching arbitrary URLs. Store file IDs not public paths. Use transactions for writes plus activity events. Queue expensive jobs after commit; idempotency keys and bounded retries. Search indexes extracted text, always scope to authorized workspace/project before returning snippets.

## HTTP surface (proposed)

All workspace routes use `/w/{workspace}`; projects `/w/{workspace}/projects/{project}`. GET list/show, POST create, PATCH update, DELETE trash; restore POST. Nested `/items`, `/documents`, `/reports`, `/time-entries`, `/journal`, `/activity`, `/meetings`, `/repositories`, `/deployments`; `/reports/{report}/export` POST creates export job; private download GET by export ID. `/search`, `/inbox`, `/timer/start`, `/timer/stop` authenticated and scoped. OAuth redirects/callbacks; GitHub webhook separate endpoint, signed and replay-safe. Route model binding scoped; policies independently enforce ownership. Workspace chooser `/workspaces`; account settings `/settings`. No public registration route initially.

## Tenancy as implemented (F04)

- `{workspace}` is the numeric ID. Slugs are unique only per owner, so they can't identify a workspace in a URL. The binding in `AppServiceProvider` resolves the ID only among the signed-in user's memberships. Any other workspace returns 404, so a guessed ID looks the same as one that doesn't exist.
- Workspace routes go inside the `w/{workspace}` group in `routes/web.php`, which applies `can:view,workspace`. Mutations add `can:update,workspace` or a stricter ability. `WorkspacePolicy` checks membership on its own, so it still protects a route that skips the binding.
- Child records such as projects must bind with `scopeBindings()` under `{workspace}` and have their own policy. They also need a test that a second tenant gets 404 on read and on write.
- `EnsurePersonalWorkspace` gives each user an owner workspace. It runs from `user:create`, the seeder and the first dashboard visit, and it's idempotent.
- `DeleteAccount` deletes the workspaces a user owns. Extend it when modules add workspace data. Their RESTRICT foreign keys make a missed case fail instead of leaving orphaned rows.
- Domain code lives in `app/Modules/<Domain>`. Models use `#[UseFactory]` and `#[UsePolicy]`. Identity code stays in the starter kit's `app/` locations.

## Deployment gates

Native PHP, Composer, Node, MySQL locally. Pin supported versions after hPanel check. Build assets and run tests in CI, upload artifact over SSH with protected secrets, run compatible migrations, atomically switch release if host permits, smoke test and rollback code if needed. Webroot must be Laravel public directory only. APP_DEBUG=false, HTTPS, secure cookies. Cron invokes scheduler at supported interval; use bounded queue worker runs with overlap lock, no infinite workers. Verify host limits and backup access. Store backups encrypted outside webroot; offsite recommended. Document restore with isolated test DB. Do not deploy confidential data without authorization.

## Testing

Unit: progress, intervals, report metrics, nesting cycles, custom fields, currency. Feature: auth, OAuth linking, CRUD, cross-tenant ID guessing, search snippets, exports, uploads, queued jobs, soft-delete/restore, account export. Frontend: editor autosave conflict, filters, board keyboard actions, theme, timer, palette. E2E smoke: create project/task/doc/report and export; French accents and multi-page PDF. Use MySQL in integration tests (SQLite differs in JSON/FULLTEXT). Test backups and restore before live use.
