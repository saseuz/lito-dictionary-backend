# Lito Dictionary project instructions

## Working together

- Act as the user's senior developer and learning partner. Explain important design choices in simple language after each milestone: what changed, why, how it was verified, and what remains.
- First read `docs/project-status.md`, `docs/architecture.md`, relevant ADRs, and the code being changed. Inspect Git status/history when available. Do not rebuild completed features or overwrite user changes. If history is unavailable, report that fact; never invent commit history or initialize a replacement repository.
- Continue the next authorized milestone without repeated confirmation. Ask when a decision materially changes architecture, licensing, data ownership, security, or product behavior, or when genuinely blocked.
- Update `docs/project-status.md` after every milestone. Record verification commands/results, limitations, pending migrations, decisions, and the next step. Keep proposals distinct from approved or implemented work.

## Architecture to preserve

- The directory containing this file (`backend/` in the surrounding workspace) is the project root. All project paths and commands in these instructions and `docs/` are relative to that directory unless stated otherwise.
- Stack: Laravel 13, React 19, Inertia 3. Spatie Laravel Permission is locked at 8.3.0; do not upgrade it incidentally.
- The React/Inertia dashboard is for Admins. `App\Models\Admin` uses UUID IDs and the `admin` session guard/provider. Admin routes are under `/admin`.
- `App\Models\User` retains integer IDs and the `web` guard/provider for future end users. Keep the configured default guard `web`. Never add Admin RBAC or Admin-only authentication features to User.
- Preserve `UseAdminGuard` timing: choose the Admin guard before the container Guard binding/session handler is resolved, restore it after the request and session save. Keep Fortify's installed login pipeline, throttling, remember-me, session regeneration, and logout.
- Admin registration, password reset, email verification, two-factor, passkeys, and Admin settings are outside the current feature scope. Existing User scaffolding is not an implemented public website.
- Future public website: Next.js. Future browser extension: React, TypeScript, Vite. Their end-user API/auth design is not yet implemented or approved.
- Primary dictionary source: English Wiktionary via Kaikki's maintained raw Wiktextract export, approved on 2026-10-09 (ADR 001). Preserve text attribution/share-alike obligations and handle audio/quotation rights separately. External APIs are optional enrichment/fallback, not a required lookup dependency.

## Authorization rules

- Every provisioned Admin has exactly one role. The unique `(model_type, model_id)` constraint guarantees **at most** one; transactions and provisioning enforce the required assignment. Legacy roleless accounts can still exist.
- Roles and permissions use `guard_name=admin`; teams stay disabled. Keep integer role/permission IDs and UUID-compatible polymorphic model IDs.
- Permissions belong to roles. No application command, service, route, or UI may give permissions directly to Admins. Spatie's `HasRoles` still exposes those methods; our schema does not forbid direct permission rows. Do not use fragile trait overrides or triggers.
- Use `can()`/Gate and resource policies. Only Admins with the `super-admin` role receive the Gate override; return `null` for other accounts. Do not substitute Spatie checks that skip Gate semantics in application authorization.
- Business protections belong in shared mutation actions, because Gate overrides can bypass policies: no renaming/deleting `super-admin`, self-deletion, final-super deletion/demotion, or deleting assigned roles. Only super administrators may modify super accounts or grant the super role through HTTP. Ordinary Admins may grant only permissions they possess, including through role changes.
- Reuse `AssignAdminRole`; keep its console provisioning path trusted/local and its final-super protection mandatory. HTTP callers must pass the actor explicitly. Do not expose actorless provisioning through web routes or user-controlled jobs.
- Acquire the shared super-admin role lock before reading/changing authorization state. Keep this row present after bootstrap. SQLite tests do not prove MySQL/PostgreSQL concurrency behavior; verify on the chosen production engine before deployment.
- Permission names/groups are code-defined. Catalog UI is read-only. Seeders are idempotent and must not create accounts, assign account roles, or reset role permission choices.

## Code conventions

- Keep controllers thin, validate with Form Requests, authorize each operation/field separately, and put mutations in small actions/services. Reject unknown or unauthorized submitted fields; UI hiding is not security.
- Keep scalar model attributes separate from role/permission data. Use transactions and database constraints for multi-record invariants. Keep credentials hidden; allow model casts to hash passwords.
- Add return/parameter types and meaningful collection/relationship PHPDoc. Use the project's Pint and Larastan configuration; do not silence errors with baselines or ignore comments.
- Reuse existing React layouts, shadcn components, and styles. Admin UUIDs are strings in TypeScript. Share a small explicit capability map; retain backend checks.
- Use Wayfinder helpers; regenerate through `php artisan wayfinder:generate --with-form` or the frontend build after route changes. Do not hand-edit generated route/action helpers.
- Add dependencies only for a concrete need. Do not edit `vendor/` or `node_modules/`.

## Database and data safety

- Never run `migrate:fresh`, `db:wipe`, database reset/rollback, or destructive commands against the application database. Never truncate/drop application data to make tests pass.
- Do not apply application migrations, seeders, bulk imports, or account changes without task authorization. Creating migration files and testing them on isolated databases is allowed. Read-only `migrate:status` is allowed.
- Inspect scripts before running them: `composer setup` installs dependencies and runs application migrations; plain `db:seed` invokes a starter `DatabaseSeeder` that creates a User. Neither is a harmless check.
- Use `Tests\Concerns\UsesIsolatedDatabase` for database tests. It pins SQLite `:memory:`, clears DB URL influence, and runs normal migrations. Use only explicit disposable databases for persistent-session/browser/concurrency tests.
- Do not reveal `.env` secrets, passwords, account data, tokens, or credentials. Interactive provisioning uses hidden password input and no password CLI arguments.
- `sessions.user_id` intentionally supports both UUID and integer identifiers without an account foreign key. Its migration deliberately refuses unsafe conversion back to integers.
- Source approval is recorded in ADR 001. The schema was approved on 2026-10-09 and the tiny fixture vertical slice is implemented; do not treat source approval as authorization for an application database bulk import. Consult `docs/dictionary-domain-design.md` for the approved schema and `docs/dictionary-import.md` for implemented operations. Keep tiny licensed fixtures, source attribution, checksums/version metadata, and idempotency in the eventual import design.

## Verification

Run commands from the project root (the directory containing `artisan` and this file), using appropriate checks for the changes:

```sh
vendor/bin/pest tests/Feature/<RelevantTest>.php
vendor/bin/pest
vendor/bin/pint <changed PHP paths>
vendor/bin/pint --test
vendor/bin/phpstan analyse --no-progress --memory-limit=1G
npm run types:check
npm run build
```

- Run focused tests before the full suite for behavior changes. For Admin checkpoint verification run the full suite, Pint, PHP static analysis, TypeScript, and build. For later documentation-only edits, validate links/content rather than rerunning unrelated tests.
- Inspect rendered UI when changing pages and browser tooling is available; use disposable data. Otherwise report manual visual checks still needed.
- Use real login/database-session tests for auth changes, not only `actingAs`/array sessions. Include cross-guard rejection, unauthorized HTTP submissions, transaction rollback, and refreshed authorization when changing RBAC.
- Report skipped tests and warnings honestly. Disabled Fortify feature tests are intentional skips, not evidence those features work. Never delete tests to obtain a green run.
- PHPStan workers need local sockets; this environment may require tool escalation. Its optional Turbo extension may warn under Herd Lite, and the default 128 MB limit is insufficient. Do not alter vendor files to work around the environment.
