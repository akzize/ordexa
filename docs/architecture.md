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

## Editor content as implemented (M06)

- **Library:** BlockNote 0.57 (`@blocknote/core`, `@blocknote/react` and `@blocknote/shadcn`, all MPL-2.0). The shadcn UI styles itself with the app's theme variables. The editor is lazy-loaded and mounted only after hydration (`components/block-editor.tsx`), so SSR never runs it and the main bundle doesn't carry it.
- **Where it's used:** task and bug descriptions (`work_items.content_id`) and project notes (`projects.notes_content_id`). Each owner points at one `contents` row, created on its first save.
- **Validation:** `App\Modules\Content\BlockDocument` validates every save against the same block allowlist the editor offers. That list is paragraph, heading levels 1–3 (the server accepts 1–6), quote, bullet, numbered and check list items, code, divider and image. Unknown props are dropped and anything else is rejected. Links may only use http, https or mailto. Images must be an upload from the same project, stored as the relative `/w/{workspace}/files/{id}` path, so documents never reference remote resources. The validator also extracts `plain_text` for search.
- **Autosave and conflicts:**
    - The editor saves about one second after typing stops, to `PUT …/items/{item}/description` or `PUT …/projects/{project}/notes`.
    - Each save sends the revision it started from, and `SaveContent` compares it with the stored one under a row lock. A stale revision returns 409 with the current document, and the editor asks whether to load that version or keep its own. Nothing is overwritten silently.
    - The client logic lives in `lib/autosave.ts` and is unit-tested.
- **Verbatim text:** the global `TrimStrings` and `ConvertEmptyStringsToNull` middleware skip the two save paths (`bootstrap/app.php`). Otherwise they would remove spaces between styled runs and turn BlockNote's empty strings into null.
- **Uploads:** images only (PNG, JPEG, GIF, WebP), at most 10 MB, with the type checked from the file's content. SVG is excluded. This is the owner's decision for the PRD's open question on attachment types. Files are stored on the private disk under random names and served only by `GET /w/{workspace}/files/{file}`, which checks workspace membership and sends `nosniff` and a sandboxing CSP.
- **Known gap:** an image removed from a document keeps its stored file, because only the attachment row goes. A cleanup job for unreferenced uploads isn't built yet.

## Deployment gates

Native PHP, Composer, Node, MySQL locally. Pin supported versions after hPanel check. Build assets and run tests in CI, upload artifact over SSH with protected secrets, run compatible migrations, atomically switch release if host permits, smoke test and rollback code if needed. Webroot must be Laravel public directory only. APP_DEBUG=false, HTTPS, secure cookies. Cron invokes scheduler at supported interval; use bounded queue worker runs with overlap lock, no infinite workers. Verify host limits and backup access. Store backups encrypted outside webroot; offsite recommended. Document restore with isolated test DB. Do not deploy confidential data without authorization.

## Testing

Unit: progress, intervals, report metrics, nesting cycles, custom fields, currency. Feature: auth, OAuth linking, CRUD, cross-tenant ID guessing, search snippets, exports, uploads, queued jobs, soft-delete/restore, account export. Frontend: editor autosave conflict, filters, board keyboard actions, theme, timer, palette. E2E smoke: create project/task/doc/report and export; French accents and multi-page PDF. Use MySQL in integration tests (SQLite differs in JSON/FULLTEXT). Test backups and restore before live use.
