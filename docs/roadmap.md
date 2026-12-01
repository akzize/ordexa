# Incremental roadmap

Use backlog.csv as Kanban source; complexity is relative, not a time estimate. WIP limit 1 major slice. Ready = dependencies accepted, scope clear; Done = migrations, policy, UI, tests, docs, deployed smoke.

- **F01 (0) Runtime proof** — Document verified limits and fallback for unsupported features
- **F02 (0) Application bootstrap** — Fresh checkout starts with documented setup; CI checks pass
- **F03 (0) Identity** — Only provisioned account can access; sign out all invalidates sessions
- **F04 (0) Tenant foundation** — Two synthetic tenants cannot read or mutate each other
- **F05 (0) Shell and design** — Keyboard navigation and light/dark/system work
- **F06 (0) Operations** — Restore synthetic DB/files; webroot private; failed CI blocks deployment
- **M01 (1A) Projects** — Create/edit/archive/restore scoped project; no cycles
- **M02 (1A) Tasks and history** — Task transitions persist history; nested cross-project links denied
- **M03 (1A) Table and list** — Both views show same data; reload preserves edits
- **M04 (1A) Kanban** — Move updates status once; rejected move rolls back
- **M05 (1A) Bug tracking** — Bug resolution timestamp recorded; task links scoped
- **M06 (1B) Block editor** — Reload preserves blocks; conflict is surfaced; private images authorized
- **M07 (1B) Documentation** — Move/restore pages without cycles or lost content
- **M08 (1B) Manual reports** — All period types accepted; report stays editable and scoped
- **M09 (1B) Exports** — Multi-page PDF and Markdown export; unsupported blocks explicit
- **M10 (1C) Time tracking** — Single active timer; reload sync; invalid interval rejected
- **M11 (1C) Journal** — Journal saved without project if workspace-level
- **M12 (1C) Calendar and gallery** — Unscheduled tasks remain discoverable; edits reflected across views
- **M13 (1C) Analytics** — Metrics match seeded history; denominators documented
- **M14 (1C) Search and palette** — Search only authorized results; commands accessible
- **M15 (1C) Notifications** — Repeated job creates no duplicate; actions authorized
- **M16 (1C) Release gate** — All MVP selected capabilities pass; no confidential data without approval
- **N01 (2) Workspace management** — Authorized global/scoped views agree
- **N02 (2) Custom statuses and fields** — Fields typed and filters correct
- **N03 (2) Advanced knowledge** — Links resolve within scope; duplication remaps internal links
- **N04 (2) GitHub integration** — Replay safe; revoke integration; no write without approval
- **N05 (2) Developer operations** — Meeting actions link to tasks; recurrence idempotent
- **N06 (2) Advanced reports/editor** — Export preserves supported blocks and snapshot
- **N07 (3) Freelance module** — Currency-safe totals; client scope; no invoice pipeline
- **N08 (3) Teams and portability** — Revoked users lose all access; export scoped; ownership handled
- **N09 (3) UX enhancements** — Reduced motion and no private offline cache

Phase 1A gives a usable task tracker; 1B delivers primary report workflow; 1C finishes selected MVP. Future phases are provisional, not commitments. No real ANEF data until authorized.
