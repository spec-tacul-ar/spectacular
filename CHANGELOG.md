# Changelog

## v3.0.0

Spectacular 3 turns the specification into a working space for teams and AI agents. Acceptance criteria now drive delivery, agents can author specifications through MCP, public links let teams share read-only specifications, and every edit has a durable revision trail.

### Added

- Added acceptance criteria with independent readiness tracking. Requirements now distinguish Open, Blocked, Draft, Implemented and Verified states; implementation is derived from completed criteria, while verification records a human sign-off.
- Added project publishing with stable public slugs and a read-only specification page. Signed-in users can follow public specifications to keep them in their project list and track changes.
- Expanded MCP from specification reads to focused authoring and organisation tools for projects, roles, features, requirements, criteria, assignments and unknowns. Agents can create projects, inspect entity history and request incremental project changes.
- Added persistent, project-wide revision records with account and AI attribution, revision history reads and reliable change checkpoints for MCP clients.
- Added requirement cloning and clearer project organisation controls.

### Changed

- Replaced task checklists with acceptance criteria throughout the application, API, exports and MCP. Criteria can be reordered and moved between requirements; their readiness is separate from human verification.
- Replaced collaborator records with participants so read-only followers can coexist with owners, editors and viewers.
- Moved revision data from compressed per-record history fields into a shared revisions table. Project activity and MCP change feeds now derive from that history.
- Hardened nested validation, project organisation, revision writes and social sign-in handling.

### Removed

- Removed the feedback and comments feature. Existing comments are exported to `storage/app/private/comments-export.csv` before the comments table is removed.
- Removed the task-based API and MCP operations. Integrations must use criteria instead.
- Removed the legacy solo-project migration command. Installations that still need to assign ownership to solo projects must do so before upgrading from a version that includes that command.

### Upgrade Notes

- Back up the database before upgrading. The criteria migration appends each non-deleted task name and a `[Complete]` marker for completed tasks to the parent requirement description, then removes task rows and task history. These values remain stored as description text; they are not converted into structured criteria. New criteria start empty. This migration cannot be reversed.
- Existing task-based API, MCP and project import integrations must move to criteria. Collaboration API endpoints now use participant terminology; the MCP interface does not manage collaborators or participants. Comment endpoints have been removed.
- Existing comments are retained in the private CSV export at `storage/app/private/comments-export.csv`. Keep a copy of this file if you need the archive; comments are no longer available in the application.
- The upgrade permanently purges projects that were already soft-deleted. This migration cannot be reversed.
- Descriptions over 10,000 characters must be shortened before further edits. On MySQL or MariaDB, if appending the task list makes a description exceed the `TEXT` column limit of 65,535 bytes, the migration fails; shorten the source description or task list before retrying.
- Public slugs remain reserved after unpublishing or deleting a project and cannot be assigned to another project.

## v2.0.0 - 2026-06-10

Spectacular 2.0.0 is a major release focused on making specifications directly usable by AI coding agents while strengthening the account, collaboration, authentication, and API foundations.

### Highlights

- Added a built-in, read-only MCP server at `/mcp/specifications` so AI coding agents can list specifications, fetch a full project, inspect individual items, and retrieve changes since a timestamp.
- Added OAuth authorization for remote MCP clients, with account-managed bearer tokens for clients that need manual `Authorization: Bearer` authentication.
- Added an Account integrations page for viewing active OAuth tokens, creating bearer tokens, and revoking access.
- Added AI-assisted development documentation, including setup guides for Codex, Cursor, Claude, and generic MCP usage.
- Added Socialite provider support for Google, GitHub, and LinkedIn OpenID.
- Added email verification and self-hosting controls for registration and verification.
- Added project, feature, and requirement activity tracking so integrations can efficiently detect changed specifications.
- Added requirement actions for blocking and unblocking requirements, appending notes, toggling tasks, and marking every task in a requirement complete.
- Added `spectacular:solo:migrate` for assigning legacy solo projects to an account.
- Added `spectacular:oauth` to prepare Passport keys and personal access clients during setup.

### Changed

- Repositioned Spectacular as an AI-assisted specification workspace, with the README and docs now centered on MCP workflows and agent setup.
- Replaced Sanctum personal access tokens with Laravel Passport/OAuth for API and MCP authentication.
- Renamed contributors to collaborations and moved per-account read state onto collaborations.
- Removed estimate fields from projects and tasks. Existing task estimates are preserved during migration by appending them to task names.
- Simplified progress reporting around task completion, unknowns, blockers, collaboration counts, and archived projects.
- Normalized API action names and routes around create, index, show, edit, and focused partial-update actions.
- Moved project exports to dedicated `/exports/{project}/{type}` routes protected by project authorization.
- Updated frontend structure under `resources/js/app` and refreshed dependencies, including the OAuth/MCP packages needed for v2.

### Fixed

- Hardened nested API validation so task and unknown IDs cannot be reused across requirements or projects.
- Prevented feature edits from moving a feature into another project.
- Tightened authorization around archived projects, project exports, collaborations, assignments, and token revocation.
- Improved the estimate-removal migration so existing task estimates are retained in task names instead of being silently lost.

### Upgrade Notes

- Existing self-hosted solo installs should create or register the account that will own their projects, then run `php artisan spectacular:solo:migrate your-email@example.com`.
- `composer setup` now runs `spectacular:oauth`; deploys that do not use `composer setup` should run `php artisan spectacular:oauth` after migrating.
- API and MCP access now requires Passport authentication and a verified account unless verification is disabled with `SPECTACULAR_ENABLE_VERIFICATION=false`.
- The old solo-mode and configurable app-path settings have been removed. The app now lives under `/app`.
- Existing integrations should review API route changes, export URL changes, the contributor-to-collaboration rename, and the removal of task estimate fields.
