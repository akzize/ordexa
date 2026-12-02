# Relational schema specification (proposed)

MySQL 8-compatible baseline, verify host version. All IDs unsigned bigint PK auto increment unless noted. FK types match IDs; timestamps UTC; `created_at, updated_at` on mutable rows; `deleted_at` on trashable entities. `str`=varchar(255), `text`=TEXT, `json`=JSON, `dt`=DATETIME, `bool`=BOOLEAN, `money`=DECIMAL(18,4), `date`=DATE, `int`=unsigned int. Fields required unless marked ?. Foreign keys use RESTRICT by default, CASCADE only for dependent pivot rows on authorized purge. Workspace/project IDs are mandatory on scoped rows; use composite FKs to parent scoped unique keys to reject cross-tenant references. Policies must still enforce access. Scope labels: M=MVP, F=future. This is a design specification, not executable migrations.

## users (M)

name:str,email:str unique,password:str?,locale:str,timezone:str,theme:str,density:str,remember_token:str?,email_verified_at:dt?

## social_accounts (M)

user_id:FK users,provider:str,provider_user_id:str,token_encrypted:text?,refresh_encrypted:text?; unique(provider,provider_user_id)

## sessions (M)

id:varchar PK,user_id:FK users?,payload:text,last_activity:int,ip_address:str?,user_agent:text?

## workspaces (M)

owner_id:FK users,name:str,slug:str,kind:str,settings:json; unique(owner_id,slug)

## workspace_members (M)

workspace_id:FK workspaces,user_id:FK users,role:str; unique(workspace_id,user_id)

## project_members (F)

project_id:FK projects,user_id:FK users,role:str; unique(project_id,user_id)

## invitations (F)

workspace_id:FK workspaces,project_id:FK projects?,email:str?,token_hash:str unique,role:str,expires_at:dt,accepted_at:dt?,revoked_at:dt?

## projects (M)

workspace_id:FK workspaces,parent_id:FK projects?,name:str,slug:str,description:text?,status:str,progress_mode:str,manual_progress:int?,start_date:date?,due_date:date?,icon:str?,color:str?,cover_file_id:FK files?,archived_at:dt?; unique(workspace_id,slug)

## project_modules (M)

project_id:FK projects,module_key:str,enabled:bool,settings:json; unique(project_id,module_key)

## statuses (M)

project_id:FK projects,name:str,category:str,color:str,position:int; unique(project_id,name)

## work_items (M)

project_id:FK projects,parent_id:FK work_items?,status_id:FK statuses,assignee_id:FK users?,creator_id:FK users,type:str,category:str,title:str,priority:str,position:decimal(20,8),due_at:dt?,estimated_minutes:int?,completed_at:dt?,content_id:FK contents?,cover_file_id:FK files?; index(project_id,status_id,position); index(project_id,due_at)

## bug_details (M)

work_item_id:FK work_items unique,severity:str,steps:text?,expected:text?,actual:text?,affected_version:str?,environment:str?,resolution:text?,resolved_at:dt?

## item_links (M)

source_id:FK work_items,target_id:FK work_items,kind:str; unique(source_id,target_id,kind)

Implemented in M05 with `project_id` carried on the row: both ends reference `work_items(project_id, id)`, so the database rejects cross-project links. Kind `relates` (bug to related task). Self-links are rejected in `SaveWorkItem::link()`.

## item_history (M)

work_item_id:FK work_items,actor_id:FK users?,field:str,old_value:json?,new_value:json?,occurred_at:dt; index(work_item_id,occurred_at)

## contents (M)

workspace_id:FK workspaces,project_id:FK projects?,blocks:json,plain_text:longtext,schema_version:int,revision:int; FULLTEXT(plain_text)

Implemented in M06 with `files` and `attachments` as specified. Additions:

- `work_items.content_id` now references `contents`.
- `projects.notes_content_id` (nullable) holds the project notes document. The owner asked for project notes, so this column goes beyond the original proposal.
- The FULLTEXT index on `plain_text` is created on MySQL only, because SQLite doesn't support it.
- `revision` starts at 1 and increases by one on every save.

## content_versions (F)

content_id:FK contents,revision:int,blocks:json,author_id:FK users,created_at:dt; unique(content_id,revision)

## documents (M)

project_id:FK projects,parent_id:FK documents?,content_id:FK contents?,kind:str,title:str,position:int,icon:str?,cover_file_id:FK files?,review_due_at:dt?,last_reviewed_at:dt?,pinned:bool; index(project_id,parent_id,position)

## files (M)

workspace_id:FK workspaces,project_id:FK projects?,uploader_id:FK users,disk:str,path:str unique,original_name:str,mime:str,size_bytes:bigint,sha256:char(64)

## attachments (M)

file_id:FK files,content_id:FK contents; unique(file_id,content_id)

## content_links (F)

source_content_id:FK contents,target_kind:str,target_id:bigint; unique(source_content_id,target_kind,target_id); index(target_kind,target_id)

## templates (F)

workspace_id:FK workspaces?,kind:str,name:str,locale:str,definition:json,is_builtin:bool

## reports (M)

project_id:FK projects,content_id:FK contents,author_id:FK users,template_id:FK templates?,title:str,period_type:str,period_start:date,period_end:date,locale:str,branding:json,state:str,snapshot:json?,finalized_at:dt?

## report_exports (M)

report_id:FK reports,file_id:FK files?,requested_by:FK users,format:str,state:str,source_revision:int,error_code:str?

## time_entries (M)

project_id:FK projects,work_item_id:FK work_items?,user_id:FK users,category:str,start_at:dt,end_at:dt?,note:text?,source:str; index(user_id,start_at); index(project_id,start_at)

## active_timers (M)

user_id:FK users unique,time_entry_id:FK time_entries unique

## journal_entries (M)

workspace_id:FK workspaces,project_id:FK projects?,author_id:FK users,content_id:FK contents,title:str,entry_date:date; index(workspace_id,entry_date)

## activities (M)

workspace_id:FK workspaces,project_id:FK projects?,actor_id:FK users?,kind:str,source:str,subject_kind:str,subject_id:bigint?,payload:json,occurred_at:dt; index(workspace_id,occurred_at)

## progress_snapshots (M)

project_id:FK projects,progress:int,recorded_at:dt; index(project_id,recorded_at)

## field_definitions (F)

project_id:FK projects,entity_type:str,name:str,kind:str,config:json; unique(project_id,entity_type,name)

## field_values (F)

definition_id:FK field_definitions,entity_id:bigint,value:json; unique(definition_id,entity_id)

## saved_views (M)

project_id:FK projects,user_id:FK users,entity_type:str,kind:str,name:str,config:json

## favorites (M)

user_id:FK users,project_id:FK projects; unique(user_id,project_id)

## meetings (F)

project_id:FK projects,content_id:FK contents,title:str,meeting_at:dt,participants:json,agenda:text?,decisions:text?,follow_up_at:dt?

## meeting_actions (F)

meeting_id:FK meetings,work_item_id:FK work_items; unique(meeting_id,work_item_id)

## adrs (F)

project_id:FK projects,content_id:FK contents,title:str,decision_date:date,status:str

## bookmarks (F)

project_id:FK projects,title:str,url:text

## integrations (F)

workspace_id:FK workspaces,provider:str,installation_ref:str,secret_encrypted:text?,settings:json,state:str

## repositories (F)

project_id:FK projects,integration_id:FK integrations?,external_id:str?,url:text,stack:json; unique(project_id,external_id)

## git_events (F)

repository_id:FK repositories,kind:str,external_key:str,occurred_at:dt,payload:json; unique(repository_id,kind,external_key)

## webhook_deliveries (F)

integration_id:FK integrations,delivery_key:str,received_at:dt,state:str; unique(integration_id,delivery_key)

## environments (F)

project_id:FK projects,name:str,url:text?; unique(project_id,name)

## deployments (F)

environment_id:FK environments,repository_id:FK repositories?,version:str,commit_sha:str?,state:str,deployed_at:dt

## recurrences (F)

project_id:FK projects,template:json,rule:str,next_run_at:dt,enabled:bool

## notifications (M)

user_id:FK users,workspace_id:FK workspaces,kind:str,payload:json,dedupe_key:str,read_at:dt?,created_at:dt; unique(user_id,dedupe_key)

## notification_preferences (M)

user_id:FK users,kind:str,in_app:bool,email:bool; unique(user_id,kind)

## audit_logs (M)

workspace_id:FK workspaces?,actor_id:FK users?,event:str,target_kind:str?,target_id:bigint?,metadata:json,occurred_at:dt; index(workspace_id,occurred_at)

## clients (F)

workspace_id:FK workspaces,name:str,company:str?,website:text?,email:str?,phone:str?,source:str,tags:json

## contracts (F)

project_id:FK projects,client_id:FK clients,kind:str,agreed_price:money?,hourly_rate:money?,currency:char(3),payment_status:str,start_date:date?,delivery_date:date?,delivered_at:dt?

## payments (F)

contract_id:FK contracts,amount:money,currency:char(3),received_at:dt,reference:str?

## expenses (F)

contract_id:FK contracts,kind:str,amount:money,currency:char(3),incurred_at:dt

## deliverables (F)

contract_id:FK contracts,title:str,requirements:text?,due_date:date?,completed_at:dt?

## communications (F)

client_id:FK clients,project_id:FK projects?,occurred_at:dt,summary:text

## support_contracts (F)

contract_id:FK contracts,start_date:date,end_date:date,terms:text?,kind:str

## support_requests (F)

support_contract_id:FK support_contracts,work_item_id:FK work_items?,title:str,state:str,opened_at:dt,closed_at:dt?

## user_preferences (M)

user_id:FK users unique,shortcuts:json,settings:json

## jobs (M)

Laravel framework database queue schema

## failed_jobs (M)

Laravel framework failed jobs schema

## password_reset_tokens (M)

Laravel framework password reset schema

## Constraints and migration sequence

1. Framework identity/session/queue tables, users and social accounts. 2. Workspaces/members, projects (defer cover FK), modules, statuses. 3. Contents, files, then add cover FKs. 4. Work items and bug details, item links/history, documents/attachments/views/favorites. 5. Templates (minimal report template table needed in MVP), reports/exports, time entries/timers, journals, activities/progress snapshots. 6. Notifications, preferences, audit logs. 7. Future extensions by dependency. Use explicit migrations for composite scoped keys and constraints; verify against actual MySQL version. Add unique(project_id,id) to project-owned parent tables, unique(workspace_id,id) to workspace-owned parents. Carry workspace_id/project_id onto child tables where needed for composite FKs (final migration refinement). Prevent self-links and ancestor cycles in transaction with locking; polymorphic references require application validation, scoped resolution and purge cleanup. Require start <= end for time/report dates, 0..100 progress, positive payments, ISO currency, valid status category. One active timer row per user; transaction lock user when starting/stopping. Index all FKs, project/title and workspace/title where useful; FULLTEXT on extracted contents and titles as separate search queries. Avoid indexing raw JSON except measured generated-column needs. Use soft deletion for projects/items/documents/reports; restrict purges with dependent data. Audit metadata excludes secrets.

## Relationships

User owns many workspaces and belongs to many via membership; workspace has projects and journal; project owns tasks, documents, reports, files, time entries and integrations through repos. Task is self-referencing, bug is a one-to-one extension. Content belongs to one scope and is referenced by each editor-bearing record; enforce one owner in action layer. Report has many export artifacts; timer points to one open entry. Client has many contracts, contract connects project and client and owns payments, expenses and deliverables. Links are directional, backlinks reverse lookup.

## Seeders and factories

Seed owner only via environment/config or CLI, no default passwords; create synthetic workspace and project, default statuses (todo, doing, done), categories and module flags. Seed English/French report templates and seven documentation templates. Factories for two isolated workspaces, owner/member, nested items, bug, document, report, timer, files and notification; test attempted cross-tenant reference, duplicate timer, trash/restore and PDF. Never seed real organizational/client records.

## Caveats

Schema covers planned domains but is not an executed or exhaustively validated migration set; exact scoped key columns and constraints must be finalized during each slice. Future tables are not to be created upfront. Templates are shared with MVP reports despite future advanced template features.

## Implementation notes

These record the decisions made when tables were implemented. The migrations are the source of truth.

**Composite scoped keys**

- `projects` has `unique(workspace_id, id)`, and `(workspace_id, parent_id)` references it.
- `statuses` and `work_items` have `unique(project_id, id)`. `work_items` references them through `(project_id, parent_id)` and `(project_id, status_id)`.
- Cross-tenant and cross-project nesting is therefore rejected by the database, as well as by validation and policies.

**Deviations from the RESTRICT default**

| Table and key                                                                         | Rule                      | Why                          |
| ------------------------------------------------------------------------------------- | ------------------------- | ---------------------------- |
| `audit_logs` actor and workspace                                                      | SET NULL                  | the trail outlives deletions |
| `activities` workspace and project                                                    | CASCADE                   | derived feed data            |
| `statuses`, `project_modules`, `item_history`, `workspace_members`, `social_accounts` | CASCADE with their parent | dependent rows               |
| `work_items` creator and assignee                                                     | SET NULL                  | items survive user deletion  |

**Deferred foreign keys**

- `projects.cover_file_id`, `work_items.content_id` and `work_items.cover_file_id` exist without FKs until `files` and `contents` arrive in M06.

**Value sets**

- Status categories: `todo`, `in_progress`, `done`. New projects get one status of each.
- Project statuses: `planned`, `active`, `on_hold`, `completed`.
- Priorities: `low`, `medium`, `high`, `urgent`.
- Work item categories follow PRD §4.

**`work_items`**

- The schema proposes trashable items, so `work_items` has `deleted_at`.

**Progress**

- Calculated progress is completed leaf tasks over all live leaf tasks, rounded down. With no tasks it's `null`.
- A leaf is a live task with no live subtasks.
