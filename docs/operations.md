# Operations

How Ordexa runs on shared hosting with no persistent processes. Anything marked **unverified** depends on the F01 host checks in [runtime-proof.md](./runtime-proof.md). Verify it on an owner-approved staging location with synthetic data before using it in production.

## Server layout

```
<deploy_root>/
  releases/<id>/    unpacked release artifacts; the newest 5 are kept
  shared/.env       production configuration; never in git or the artifact
  shared/storage/   private files, backups, logs, framework caches
  current           symlink to the live release
```

The web root must be `current/public` and nothing else. **Unverified:** whether hPanel lets `public_html` be a symlink to `<deploy_root>/current/public`, or lets you set the domain's document root to that directory. If it allows neither, stop and pick another approach. Never put the project root in `public_html`.

`storage/` holds private files and is outside the web root. The app has no public disk and no `storage:link`. Local files are never served by a signed-URL route; every download goes through a controller that checks permissions.

Editor uploads (M06) are stored under `storage/app/private/files/w{workspace}/p{project}/` with random names. Backups already include the private disk. Each upload is at most 10 MB, so check the host's PHP `upload_max_filesize` and `post_max_size` against that limit. **Unverified:** the values on the target host.

## Scheduler and queue

Add one cron entry that runs the scheduler:

```
* * * * * cd <deploy_root>/current && php artisan schedule:run >> /dev/null 2>&1
```

**Unverified:** the shortest cron interval hPanel allows, its execution time limit and the PHP CLI binary path.

| Task                                                                        | Schedule             | Bound                                                                |
| --------------------------------------------------------------------------- | -------------------- | -------------------------------------------------------------------- |
| `queue:work --stop-when-empty --max-time=<QUEUE_WORKER_MAX_TIME> --tries=3` | every scheduler run  | ends when the queue is empty or after the time limit; overlap-locked |
| `ops:backup`                                                                | daily at `BACKUP_AT` | runs only when `BACKUP_KEY` is set; overlap-locked                   |

Set `QUEUE_WORKER_MAX_TIME` (default 50 seconds) below the host's verified cron limit. If cron runs less than once a minute, the queue runs at that interval.

## Backups

`php artisan ops:backup` writes one encrypted file to the `backups` disk. The default location is `storage/app/backups`; set `BACKUP_PATH` to change it.

- **What it contains:** all application tables plus the files on the private disk. Sessions, caches, jobs, failed jobs, password-reset tokens and the migrations table are left out.
- **Encryption:** libsodium secretstream (XChaCha20-Poly1305) using `BACKUP_KEY`. This key is separate from `APP_KEY`. Each frame is authenticated, so a modified, reordered, truncated or wrong-key file is rejected.
- **Memory:** pure PHP that streams in chunks, with no `mysqldump` or `exec`, so memory use stays bounded. **Unverified:** whether the host has the `sodium` extension and how much backup time it allows.
- **Retention:** the newest `BACKUP_KEEP` backups (default 14) are kept.
- **Off-site copies:** recommended, but not automated yet. Copy the files to storage you control.

Generate a key once:

```sh
php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'
```

Store the key outside the server, for example in a password manager. A backup can't be restored without it.

## Restore

`ops:restore` writes only into an **empty** database whose migrations exactly match the backup's, and into an **empty** files directory (dotfiles are ignored). It can never overwrite live data. If anything fails, it rolls back the database transaction and deletes the files it wrote.

**Restore drill** (run before going live, then periodically), using an isolated database:

1. Add a `restore_drill` connection to the drill environment's database config, pointing at a disposable database.
2. Run `php artisan migrate --database=restore_drill --force`.
3. Run `php artisan ops:restore <backup-file> --database=restore_drill --files=/path/to/empty/dir`.
4. Compare row counts and spot-check records and files against the source.

`tests/Feature/Operations/BackupRestoreTest.php` runs this drill on every CI run with synthetic data.

**Disaster recovery:**

1. Deploy the same release to a fresh database and run its migrations; `release.sh` does this.
2. Restore with `php artisan ops:restore <file>`. It uses the default connection and the private disk, both of which must be empty.

## Deployment

[`.github/workflows/deploy.yml`](../.github/workflows/deploy.yml) builds an artifact and runs [`deploy/release.sh`](../deploy/release.sh) on the server over SSH.

- **When it runs:** only after the `tests` workflow succeeds for a push to `main`, or when started manually. A failing CI run blocks deployment.
- **Owner gate:** the job does nothing until the repository variable `DEPLOY_ENABLED` is `true`. It also runs in the `production` GitHub environment. Configure that environment with **required reviewers** so you approve each deploy.
- **Release steps:** `release.sh` unpacks the release, links `shared/.env` and `shared/storage`, runs `migrate --force` and `optimize`, then switches `current` atomically. If `<DEPLOY_URL>/up` fails, it switches back to the previous release.
- **Migrations:** rollback restores code only. Each migration must stay compatible with the previous release, so use expand-then-contract changes and no destructive migrations without approval and a backup.

Environment secrets and variables:

| Name                                        | Kind     | Purpose                                                                  |
| ------------------------------------------- | -------- | ------------------------------------------------------------------------ |
| `DEPLOY_SSH_KEY`                            | secret   | private key for a deploy-only SSH key                                    |
| `DEPLOY_KNOWN_HOSTS`                        | secret   | the server's host key line; host-key checking is strict                  |
| `DEPLOY_HOST`, `DEPLOY_PORT`, `DEPLOY_USER` | secrets  | SSH target. **Unverified:** Hostinger's SSH port and access for the plan |
| `DEPLOY_PATH`                               | secret   | `<deploy_root>` on the server                                            |
| `DEPLOY_PHP`                                | variable | PHP CLI binary, if `php` isn't the right version                         |
| `DEPLOY_URL`                                | variable | base URL for the `/up` smoke test                                        |
| `DEPLOY_ENABLED`                            | variable | set to `true` to allow deploys                                           |

The release script was tested locally: two releases, then a failed smoke test that rolled back to the previous one. It hasn't run against the real host.

## Audit log

`audit_logs` is append-only. It records:

- sign-ins, failed sign-ins, lockouts and sign-outs
- password resets and changes, and "sign out other sessions"
- linking and unlinking GitHub/Google accounts
- workspace renames
- account creation and deletion
- backups

Each entry stores the actor, workspace, target, IP address and user agent.

It never stores submitted credentials. Failed sign-ins record only which account matched, if any. Metadata keys that look like secrets are dropped. When a user or workspace is deleted, its entries stay and the link is set to null.

There's no screen for the log yet. Query it directly when needed.
