# F01 Runtime proof

Recorded 2026-12-01. F01 remains open. Planning inputs include [PRD revision 0.1](./PRD.pdf), the [architecture](./architecture.md), the [proposed database schema](./database.md), the [roadmap](./roadmap.md), and the [backlog](./backlog.csv).

## Local results

| Check                  | Result                                                                                                                                                                                                                                                                          |
| ---------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| PHP and Composer       | PHP CLI 8.5.12 passed `composer check-platform-reqs` with the installed dependencies, including a separate production-only check. The locked Symfony packages require PHP 8.4.1 or later. The current CI workflow selects PHP 8.3, which Composer rejects against the lockfile. |
| Database               | The three existing Laravel migrations ran in an isolated SQLite in-memory database. The installed database client reported MariaDB 10.11.14. The MySQL server version and compatibility remain unverified.                                                                      |
| Scheduler              | `php artisan schedule:list` reported no configured tasks. The default `schedule:run` failed because the local SQLite cache database was absent. With `CACHE_STORE=array`, the command exited successfully and reported no due tasks.                                            |
| Frontend               | Node 24.14.0 and npm 11.12.1 were available. The production build and TypeScript check passed. The build reported that optimized font fallbacks require the optional Fontaine package.                                                                                          |
| Existing backend tests | `php artisan test` reported 1 passed, 3 warnings, and 35 failures. Feature tests encountered missing tables in SQLite. The shared Pest setup has `RefreshDatabase` commented out.                                                                                               |
| Lint                   | `npm run check` flagged formatting in the existing `docs/database.md`. `composer lint:check` flagged trailing blank line formatting in 11 existing test files.                                                                                                                  |
| PHP static analysis    | The default PHPStan run reached the configured 128 MB memory limit. `composer types:check -- --memory-limit=512M` passed with a warning that its native acceleration extension could not load.                                                                                  |

## Host acceptance

Use an owner-approved private staging location and synthetic data. Record versions, observed limits, and pass/fail results. Keep account identifiers, connection details, and credentials out of the repository and shared logs.

1. Verify SSH access, compare the effective PHP versions and required extensions for web and CLI, and run `composer check-platform-reqs --no-dev` against the staged artifact. Confirm that the public document root points to Laravel's `public/` directory. Hostinger documents restricted SSH access for Premium Web or higher. [Hostinger SSH documentation](https://www.hostinger.com/support/1583645-how-to-enable-ssh-access-in-hostinger/)
2. Connect to a disposable database using the private configuration. Record the engine, version, and SQL mode from `SELECT VERSION(), @@sql_mode`. Confirm that the staged Laravel artifact can connect and run its migrations against that database. Check planned MySQL-specific capabilities against the actual engine before relying on them.
3. Configure a temporary hPanel cron job to run a short PHP CLI probe that records only a UTC timestamp and a success marker in a private file. Observe two consecutive runs, compare their timestamps with the requested cadence, and remove the probe and its schedule. Confirm the shortest permitted interval, execution timeout, and resource limits with hPanel or support. Set the bounded Laravel job runtime below the verified host limit before testing the production scheduling approach. [Hostinger cron documentation](https://www.hostinger.com/support/1583465-how-to-set-up-a-cron-job-at-hostinger/)

## BlockNote PDF and licensing

BlockNote documents the core editor under MPL 2.0 and the XL exporters under GPL 3.0 or a commercial license. The documented PDF exporter runs client-side using Typst WebAssembly. BlockNote also documents a standalone Typst exporter that can feed a separate server-side toolchain. Compatibility with Ordexa's eventual project license and the target host still needs a decision and a runtime check. [BlockNote licensing](https://www.blocknotejs.org/pricing) · [PDF exporter](https://www.blocknotejs.org/docs/features/export/pdf) · [Typst exporter](https://www.blocknotejs.org/docs/features/export/typst)

The [synthetic smoke test](../tools/runtime-proof/blocknote-pdf.mjs) runs with Node 24 and Poppler's `pdftotext`. From the repository root, install the pinned packages in a temporary directory and run the fixture there.

```sh
ordexa_probe_dir="$(mktemp -d)"
cp tools/runtime-proof/blocknote-pdf.mjs "$ordexa_probe_dir/"
(
    cd "$ordexa_probe_dir" || exit 1
    npm install --ignore-scripts --save-exact @blocknote/core@0.57.0 @blocknote/xl-pdf-exporter@0.57.0 @blocknote/xl-typst-compiler@0.57.0
    node blocknote-pdf.mjs
)
```

BlockNote 0.57.0 with Typst 0.15.1 produced a five-page, 62,133-byte PDF in approximately 0.6 seconds with approximately 272 MiB peak process RSS on the local machine. Text extraction and visual inspection confirmed the cover, generated contents, footer page numbers, French accents, local image, highlighted code, and a 70-row table that repeats its header across pages. The test rejects remote images and unmapped blocks. The exporter reported a PDF/UA declaration. Poppler read and rasterized the document, although `pdfinfo` warned about the type of the `Suspects` metadata entry. Independent PDF/UA validation remains pending.

The prototype demonstrates a Node process running the packaged WebAssembly compiler with local assets. It uses Node only for the isolated proof. Run the fixture under the target runtime before considering this path for the Laravel export job, and account for its measured memory use when checking host limits.

If an XL license or its runtime is unsuitable, the fallback for evaluation is a PHP-compatible renderer fed by a server-side allowlist mapping from validated BlockNote JSON to sanitized HTML. Resolve images from authorized private storage without fetching remote URLs. Keep Markdown available when PDF generation fails. This proposal requires the same PDF fixture and license review before adoption.

F01 acceptance still requires account-specific PHP, database, SSH, cron, and export runtime evidence. No application schema, package manifests, or backlog statuses changed.
