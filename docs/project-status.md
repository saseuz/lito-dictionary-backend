# Lito Dictionary project status

Last updated: **2026-10-18**.


## Next.js account frontend — 2026-10-18

The owner authorized frontend implementation after approving the User backend and localhost defaults. Implemented in the existing sibling `web/` repository; no application migrations, accounts, provider calls, production deployment or extension changes were performed.

- Added registration, password/passkey login, verification/resend, password recovery/reset, profile/email/password settings, recent password/passkey confirmation, passkey enrollment/rename/removal, logout/logout-all and account deletion interfaces. No learning progress or end-user dashboard was introduced.
- Added private saved vocabulary, per-word personal examples with create/edit/remove, cursor pagination, 30-day history display/remove/clear, loading/error/empty/verification/guest states, and save actions on public lookup results. Missing/provider-only words remain metadata-only bookmarks. Definition content is never copied to private tables.
- Public home/word pages retain their existing rendering boundary: definitions and source credit render on the server through anonymous no-store Laravel lookup; interactive search and save controls are client islands. Account routes render public shells only with noindex/no-referrer metadata; private data is fetched in the browser.
- Separate RTK Query session/private/public APIs use Zod validation, no persistent browser storage, immediate unused-cache removal, and a store per browser mount. Password forms call shared transport directly so credentials are not Redux mutation arguments. Cookie requests bootstrap CSRF, decode XSRF-TOKEN, include credentials and use no-store. Mutation errors are not silently retried. Session changes destroy private memory, recheck on focus/visibility, and notify other tabs without account data; the sending tab ignores its own notification.
- Explicit verified-session search submissions create independent history events. Typing, anonymous searches, word links, prefetch and public server rendering do not. Failed history requests do not prevent lookup. The UI filters expired records; Laravel remains the authoritative retention boundary.
- Changed verification notification navigation to the website `/verify-email` page while preserving Laravel’s signed backend URL. The client checks the exact configured API origin and route before sending cookies. Added a backend assertion that notification targets retain a valid signature and the correct User/email binding. Reset links already targeted the implemented frontend route.
- Browser checks used a separate `/tmp` SQLite database, unique session cookie, localhost API on 8128 and website on 3100, synthetic account, log-only mail and an original public dictionary fixture. Verified registration, restricted/verified states, signed email verification (explicitly approved by the owner), password login, vocabulary save, personal example save, search-to-history recording, desktop/mobile layouts (1366×900 and 390×844), and logout clearing a second open private tab. Temporary servers, tabs and test data were cleaned up afterward.
- Verification: web `npm run lint`, `npm run types:check`, `npm test`, and `npm run build` passed using supported Node **24.19.0**. Direct test runs confirm **20 tests** (9 account + 11 lookup); npm's test runner summarizes two files. Next build keeps public word routes dynamic and account routes as public shells. Focused Laravel User tests: **30 passed / 304 assertions**. Full Laravel suite: **167 passed / 21 intentional skips / 1,286 assertions**. Changed-file Pint, PHPStan (zero errors), and `git diff --check` passed. Existing optional Herd Turbo warning remains.
- Remaining checks: native platform/hardware passkey enrollment/assertion, browser recovery/password-change/delete flows, real mail delivery and production browser/domain/cookie configuration need a deployment/manual acceptance pass. Backend automated tests already cover credential changes, cryptographic passkey validation, deletion, retention and authorization. No new dependency or source licensing decision was made.
- Operational next step: review/apply the **three still-pending User migrations** in the intended environment, configure local mail delivery, and run the existing backend/website with localhost consistently. Migration execution and production deployment are not implied by this frontend work. See [website setup and request flow](../../web/README.md) and [User API configuration](user-api.md).

## End-user backend accounts and private dictionary API — 2026-10-18

The owner approved the [account design](../../docs/architecture/user-accounts.md), then explicitly approved backend implementation, installing Sanctum, and creating migration files. Localhost was selected for development. This milestone implements backend APIs; Next.js account UI and extension account integration remain later client milestones.

- Added Laravel Sanctum **4.3.3** only. Lockfile comparison confirms no existing dependency upgrades; Spatie remains 8.3.0. No Composer setup/post-create migrations were run.
- Added password registration/login, generic reset requests, token-based password reset, signed email verification/resend, logout/logout-all, User-scoped recent authentication, profile/password/deletion endpoints, and passkey enrollment/login/confirmation/management. Keep integer User IDs and default `web` guard; Admin Fortify and its `UseAdminGuard` timing are unchanged.
- Fixed the shared passkey package to User/web at application boot despite Fortify's Admin configuration. Challenges are purpose/User/session-bound, expire after five minutes, and use atomic replay markers; credential validation/counters use the installed WebAuthn library. No custom crypto or provider content storage.
- Added User session versions, remember-token rotation, PAT revocation, CSRF and exact private CORS origins, explicit User type checks before policies, verified-email gating, recent-auth checks, and private/no-store responses. Email changes and verification serialize on the User row so an in-flight old-email link cannot verify a new address. Existing User settings share the same account actions/version protections.
- Added metadata-only `user_vocabulary`, private `user_vocabulary_examples`, and explicit `search_history` APIs. Ownership-scoped queries/policies, unknown-field rejection on create/update, bounded cursor pagination, database uniqueness, and cascade deletion are covered. No Word/Sense model is invented. Provider-only words save as query bookmarks; definitions continue through anonymous lookup and are never copied to personal tables.
- History expires from reads at exactly 30 days; scheduled minute sweeps delete in 1,000-row batches. Retry UUIDs deduplicate only while rows exist, without extending expiry. No tombstones retain deleted history. Reset-token and expired-PAT cleanup are also scheduled. Scheduler operation, shared cache locks, backup retention, and log redaction remain deployment work.
- Token foundation supports narrow allowlisted abilities, verified owners, 30-day expiry, ten active tokens, website-only issuance/management, and current-token self-revocation. No extension UI/pairing or website token storage was added.
- Public dictionary endpoint, projection, provider binding, and no-persistence policy remain unchanged. Public CORS stays wildcard/credential-free; private cookie CORS is configured separately. Public lookup does not create history or start a User session.
- Three migrations are **pending** on the application database: personal access tokens, User auth_version, and personal dictionary tables. Read-only migration status confirmed that none was applied. All test migrations run through `UsesIsolatedDatabase` on SQLite `:memory:`; no application accounts/data, seeds, or existing passkeys were changed.
- Verification: focused User API checks, real database cookies/CSRF/remember-me tests, actual WebAuthn signatures and rejection cases using ephemeral test keys, cross-user resource checks, revocation, rollback, and 30-day/batch cleanup tests. Final `vendor/bin/pest`: **167 passed, 21 intentional skips, 1,283 assertions** (30 new User API tests included). `vendor/bin/pint --test`, `vendor/bin/phpstan analyse --no-progress --memory-limit=1G`, `npm run types:check`, and `npm run build` passed. Wayfinder helpers were regenerated with `php artisan wayfinder:generate --with-form`. Dependency comparison, `git diff --check`, and new documentation links passed.
- Limitations: production origins/RP ID/cookie isolation, real mail delivery, native authenticator browser UI, production database concurrency/collation and credential-ID capacity, backup/deletion SLAs, and broader compromise recovery remain unverified. Existing optional Herd Turbo and fontaine warnings are environment/tooling limitations; no vendor code or warning suppression was added. No frontend page changes required visual QA in this milestone.
- Next step: review/apply the three migrations in the intended local environment, then implement the Next.js account screens/private API client. Reset notification URLs already target the future `/reset-password` frontend route; login/verification/reset navigation is not yet a complete end-user website flow. Do not deploy the API alone as a completed account product.

Implementation contract and setup: [User API guide](user-api.md). Review disposition: [open decisions](../../docs/architecture/open-decisions.md). Backend started clean at `ac5d7af`; existing repository history and ignored documentation rules were preserved. No commit or replacement repository was created.

## Public website first vertical slice — 2026-10-14

Implemented the authorized public website in `lito-dictionary/web/`, beside `backend/` and `extension/`. API review was reported before scaffolding. Current stable npm release at setup: Next.js 16.4.0, React 19.3.0; TypeScript, Tailwind v4, ESLint, npm lockfile, App Router and `src/` structure. Reused the project's shadcn button/input primitives with a `components.json` configuration. Supplied Lito PNGs are copied unchanged; no new image generation or external media download.

- Home/search page, dynamic `/dictionary/[word]`, source information page, route loading/error/not-found states, responsive cream/green/gold styling, labelled forms, skip navigation, focus indicators and reduced-motion support are implemented. Pronunciation is text only. Missing fields are explained; no definitions/examples are invented.
- Full nested Zod response validation supplies TypeScript types. Shared credential-free/no-store transport encodes query parameters, times out, sanitizes failure messages and rejects malformed payloads. Source links permit only HTTP(S), and content renders as escaped text.
- Initial word pages and metadata use a request-scoped server fetch; public content is present in HTML. RTK Query is used for submitted client searches with an isolated store, no browser persistence, no polling/focus refetch and immediate unused-cache removal. Detail search navigates only; hydration does not duplicate requests. Word-link prefetch is disabled.
- Environment: server `LARAVEL_API_URL`, browser/build-time `NEXT_PUBLIC_LARAVEL_API_URL`, both API roots including `/api/v1`. `.env.example` and local defaults target Laravel on port 8000. No provider secrets were read/copied. No API route/CORS/auth configuration was changed. Sanctum remains future work.
- Verification: web `npm run lint`, `npm run types:check`, `npm test`, and `npm run build` passed. Direct `node --import tsx tests/lookup.test.ts` confirms 11 individual tests passed (the runner's test-isolated output summarizes one file). Next output marks `/dictionary/[word]` dynamic and the home/source pages static. HTTP HTML inspection confirms definition/example/pronunciation/source text outside client scripts.
- Browser verification with original CC0 fixture data: desktop 1366×900 and mobile 390×844 layouts; search preview → full detail; pronunciation/examples/credit; pending state; not-found recovery; server 429; client 503. Browser's smooth-scroll warning was corrected. No live provider calls. Fixture/dev processes are temporary and stopped after verification.
- Backend final verification: full Pest 137 passed / 21 intentional skips / 982 assertions; focused dictionary 26 passed / 225 assertions; full Pint passed; PHPStan zero errors. Optional Herd Turbo extension warning remains. No application database writes or migrations; existing pending migrations are unchanged.
- Tooling limits: host Node 22.12 is below the new lint dependency's requirement; frontend lint/type/tests also passed under downloaded Node 22.23.3. `.nvmrc` selects current Node 22 and README requires 22.13+. Build passed with local worker permission after removing only generated `.next/cache` that held a denied-socket error. No bundler downgrade or vendor edits.
- Dependency audit: production audit is clean. Full audit reports five high-severity dev-only dependency findings from the single `braces` stack-exhaustion advisory through Next's ESLint chain; latest available `braces` was still 3.0.3. No forced downgrade/override was applied.
- Parent workspace has no accessible Git repository; `web/` is local and no repository was initialized. Backend source changes are visible in its existing repository. Backend `docs/` remains ignored by the owner's existing rules. New milestone/readme/architecture links were checked; the older historical status section still references the absent retired `dictionary-import.md`.
- Next step before deployment: choose public/internal API addresses and hosting, confirm website provider terms/quota monitoring, and design trusted ingress/IP handling so server-rendered traffic does not unintentionally share a 30/minute bottleneck. No deployment, login, saved vocabulary, learning progress, extension feature or end-user dashboard was implemented.

Setup and architecture explanation: [web README](../../web/README.md), [architecture](architecture.md), [public API contract](public-lookup-api.md).

## Public website API readiness — 2026-10-14

The owner authorized the first public Next.js vertical slice and clarified the workspace root as `lito-dictionary/`. The website belongs in `../web/` beside this backend and `../extension/`; Laravel commands still run from `backend/`. The parent currently has no accessible Git repository. Backend history is available and began clean at `03211b4`; no replacement repository was initialized.

- Inspected route, Form Request, controller projection, contextual provider binding, CORS runtime configuration, normalization, rate limit, source contract and ADRs before creating the website. Current public lookup is live Merriam-Webster with `persist: false`, not the historical Kaikki flow. Preserve the existing boundary; the stale source statements in older architecture sections are not a new source decision.
- Added headword text cleanup, headword pronunciation text and per-sense provider-authored examples to the shared Merriam adapter. Nested sense groups are traversed and linked text survives markup stripping. Audio and attributed external quotations remain excluded. The response schema, routes, CORS, guards, storage policy and database are unchanged. The shared adapter also improves newly fetched Admin results; saved Admin entries are not rewritten.
- Verification: `vendor/bin/pest tests/Feature/Dictionary` passed 26 tests / 225 assertions; full `vendor/bin/pest` passed 137 with 21 intentional skips / 982 assertions. Pint passed. PHPStan passed with zero errors after correcting existing dictionary PHPDoc/cast annotations and guarding missing result origin in the public projection. Frontend verification is recorded below.
- No application migrations, seeds, imports, account changes or live provider requests were performed. No new migration is required.
- Confirmed frontend choices: Next.js App Router/TypeScript/Tailwind v4/shadcn, Redux Toolkit with RTK Query for client requests. Word content renders on the server using credential-free no-store fetch. Sanctum cookie auth is approved as the future direction, not implemented in this slice.

## Extension review and learning checkpoint — 2026-10-14

Reviewed the sibling extension's React popup, response contract, background script, browser manifest generator, build scripts, tests, and the Laravel public API/provider boundary. This checkpoint is a review; application behavior was not changed.

- Current Git evidence supersedes earlier unavailable-history notes: backend and extension are separate accessible repositories, both initially clean. Reviewed backend HEAD `03211b4` and extension HEAD `8a05afb`. Historical architecture sections below contain stale planned-extension/durable-import descriptions; current public behavior is documented in `public-lookup-api.md` and the extension README.
- Confirmed strengths: server-side provider credentials, credential-free/no-store popup requests, explicit UI states, selection-only context menus, limited API host permission, and a non-persisting public provider binding.
- Confirmed reliability finding: `extension/src/main.tsx` checks only the outer response shape before asserting `LookupData`. A synthetic `{data: {meanings: [{}], source: {}}}` passes the exact current validation and throws in the subsequent `m.senses.flatMap(...)` render calculation. Nested runtime validation and popup regression tests are proposed next work, not implemented fixes.
- Current Merriam-Webster normalization always supplies empty pronunciation/example lists. Popup support for those fields exists, but the current integration does not deliver them. Product wording should reflect that distinction; enriching the adapter remains separate work.
- Maintenance observations: the popup combines request handling and result presentation in one component; CSS contains duplicate Tailwind imports and fixed-width overrides. Existing extension tests cover the background script, not popup rendering or network states.
- Verification: extension `npm test` and `npm run check` passed. Vite development builds for Chromium, Firefox, and Safari passed using `--outDir /tmp/lito-extension-review-<target>`; checked generated background declarations and context-menu permissions. Existing loaded `dist*` folders were preserved. Lucide directive warnings remain.
- Backend verification: `vendor/bin/pest tests/Feature/Dictionary/PublicLookupTest.php tests/Feature/Dictionary/PublicMerriamLookupTest.php` passed: 8 tests, 91 assertions. Tests use `UsesIsolatedDatabase` and fixture/mocked providers. No live provider calls or application database mutations were performed.
- Limits: no native browser installation, rendered UI inspection, Safari packaging/signing, production deployment, or full Admin checkpoint was performed for this review. Builds and mocked tests do not establish native browser compatibility.
- Recommended next milestone: validate the complete lookup payload at the network boundary, then test valid results, malformed nested data, 404/422/429/503, and network failures at the popup level. This is a recommendation, not an implementation or deployment approval.

Cross-browser extension milestone: Chrome, Brave, and Edge share `extension/dist`; Firefox gets `dist-firefox` with an event background script and explicit data transmission permissions; Safari gets `dist-safari` as input to Apple's macOS packager. Shared context-menu code supports browser promises and chrome callbacks. Build and load instructions are in the extension README. Safari signing/packaging and native browser acceptance checks remain pending; mobile browsers are outside the verified scope.

Verification: context-menu tests, TypeScript checks, all three development builds, and generated manifest/asset checks passed. The pre-existing Lucide `use client` bundler warnings remain. All development outputs point to localhost; no production deployment or store submission was performed.

Logo refinement: replaced the extension's wide header/README logo with the owner's updated PNG. The square app icon is unchanged. Extension TypeScript/development build verified.

Branding update: the extension is now **Lito Dictionary**. The supplied wide logo appears in the popup header; the square artwork is used for Chrome extension/action icons and the page icon. The window title, context menu, and extension README use the new name. Original logo files are preserved in `extension/public/branding/`. README screenshots retain the previous branding and are marked accordingly.

Latest milestone: **Chrome right-click dictionary lookup.** Selected text can be looked up through a selection-only context menu. A background worker opens the existing popup UI in a small window and triggers the same public API. Only the `contextMenus` permission was added; no content scripts or page reading. This shows English meanings, not multilingual translation. Empty selections are ignored and oversized selections produce a local error. Context-menu tests and extension TypeScript/build passed; native menu interaction remains a manual Chrome check. No backend behavior or database changes.

Previous milestone: **Live Merriam-Webster extension lookup.** The owner approved live non-commercial API usage without permanent public response storage. Public lookup reuses the existing provider adapter but bypasses database reads/writes. The popup displays the official 50×50 logo and source name instead of “Our database.” The CC0 fixture is retained for tests. Admin persistence remains unchanged; retention rights remain unresolved. See [contract and policy](public-lookup-api.md) and [extension setup](../../extension/README.md).

Verification: dictionary tests 24 passed / 202 assertions; full suite 135 passed / 21 existing skips / 959 assertions. Pint and extension TypeScript/development build passed; backend frontend build passed (existing optional fontaine warning). No application migrations, seeds, or dictionary writes were performed.

The shared lookup's existing word/model variable collision was repaired: missing saved entries now send the normalized requested string to the provider. Existing Admin behavior and separate provider records remain in place.

Current milestone: **Permanent saved dictionary results.** Lookup reuses valid successful entries from `dictionary_results` without an expiry check, including existing entries with past expiry timestamps. New results use `expires_at=null`; the former TTL setting is unused and removed from configuration. The existing column is retained for database compatibility. Matching remains provider/language/exact spelling; incomplete legacy payloads are fetched again, misses retry, and provider errors are not saved. The Kaikki importer and normalized storage were retired. See [ADR 002](adr/002-provider-backed-dictionary-lookup.md) for historical provider design.

Retention verification: focused dictionary tests passed (16 tests, 111 assertions), including a ten-year time advance and an assertion that only the initial API request occurred. Pint passed. No application database migration or write was performed for this retention change.

## Audit evidence and repository state

- Inspected application code, dependency manifests/locks, installed package versions, migrations, routes, Form Requests, policies, shared actions, provisioning commands, React forms/pages, and tests.
- Git history could not be inspected: the visible project `.git` and parent workspace `.git` directories contain no Git metadata; `git status`/`git log` report “not a git repository.” No commit IDs, branch, clean working tree, or authorship claims can be made. Do not recreate Git metadata to work around this. Recheck history when it becomes accessible.
- The owner moved `AGENTS.md` and `docs/` into the project folder, `backend/` in the surrounding workspace. All paths below are relative to this project root. The current `.gitignore` excludes `AGENTS.md` and `/docs`; that owner choice is preserved. These documents are present locally but will not be tracked by ordinary Git adds while those rules remain. Local documentation links were checked after the move and each dictionary milestone.
- The previous task's Admin functionality was already implemented. This audit preserved it and closed a verification gap: PHPStan reported 48 findings. Added return/collection/relationship types, typed route-model access, single-role query results, and explicit web-User narrowing in existing settings code. PHPStan now reports zero errors; no errors were suppressed and vendor code was not changed.

## Current architecture and versions

| Component | Observed state |
| --- | --- |
| Laravel | 13.35.0 installed/locked; project targets Laravel 13 |
| PHP | CLI 8.4.1; manifest requires `^8.3` |
| React | 19.3.0 installed |
| Inertia | Laravel adapter 3.5.1; React adapter 3.8.0 |
| Fortify | 1.41.0, Admin guard and `/admin` prefix |
| Spatie Permission | 8.3.0; teams disabled |
| Admin | UUID model, `admins` provider, `admin` session guard |
| End users | Integer User model and `web` guard/provider preserved; default guard remains web |
| Local database/session | Configured SQLite and database sessions; tests use isolated SQLite |
| Future clients | Next.js website; React/TypeScript/Vite extension; neither implemented yet |

See [architecture](architecture.md) for request flow and the distinction between installed scaffolding and planned product features.

## Completed features

| Feature | Main implementation | Verification evidence |
| --- | --- | --- |
| Admin accounts and isolated guard | `app/Models/Admin.php`, `config/auth.php` | `AdminFoundationTest` |
| UUID-compatible session metadata | `2026_10_08_000001_make_session_user_ids_strings.php` | `SessionStorageTest` |
| Admin login/dashboard/logout | Fortify config/provider, `UseAdminGuard`, web routes | `AdminAuthenticationTest`: real login, database session persistence, throttling, guard isolation |
| Spatie foundation | Permission config, UUID pivots, Admin trait/guard | `AdminPermissionTest` |
| Exactly one role during provisioning | `AssignAdminRole`, unique pivot migration, transactional commands | `AdminRoleAssignmentTest`, `SingleRoleMigrationTest`, command tests |
| Interactive provisioning | `app:create-admin`, `app:assign-admin-role` | Hidden-password validation, explicit selection, cancellation, rollback tests |
| Code-defined grouped permission catalog | `AdminPermissionCatalog`, Permission/PermissionGroup, `AdminAuthorizationSeeder` | `AdminAuthorizationCatalogTest` and seeder tests |
| Authorization and protected mutations | Policies, Admin-only Gate override, `AdminMutations`, `ManageAdmins`, `ManageRoles` | `AdminManagementInvariantsTest`, including CLI final-super protection |
| Admin management | Searchable paginated list; create/edit/delete; single role selection | `AdminManagementHttpTest`: CRUD, validation, guard isolation, forbidden fields, privilege escalation |
| Role management / catalog UI | Paginated roles, grouped permission checkboxes, read-only catalog, capability navigation | HTTP tests, TypeScript, build; generated Wayfinder helpers |
| Dictionary domain foundation | Fourteen `dictionary_` tables and `App\Models\Dictionary` models | Isolated migrations; uniqueness/FK/relation-scope tests |
| Durable dictionary import | Retained schema only; no active importer | Choose and approve a future source before building another importer |
| Exact dictionary lookup / Admin detail | `LookupWord`, Form Request/policy, React lookup, `dictionary.view` | HTTP guard/capability/validation tests, case/Unicode tests, desktop/mobile browser checks |

The module's requested behavior is implemented and the automated checkpoint passes. This is not a claim that the code has received a production security or concurrency certification.

## Important decisions

- Admins and end users remain separate account domains. Admin credentials cannot authenticate as a User and User credentials cannot authenticate as an Admin.
- Exactly one role is required when provisioning completes. The database enforces **at most one**, so legacy roleless Admins remain possible.
- Only roles receive permissions through application flows. `model_has_permissions` remains a package table; neither the database nor `HasRoles` prevents direct Admin writes by arbitrary code.
- Super-admin access goes through Laravel Gate. Business invariants are enforced inside shared transaction actions because a Gate override can bypass policies.
- Every relevant authorization mutation uses the stable super-role lock. Bootstrap requires the `super-admin` role to exist; production engine concurrency remains unverified.
- Permissions/groups are code-defined; their UI is read-only. Seeders preserve role permission selections and never provision accounts.
- The existing local CLI provisioning commands are trusted operator tools. They use the shared assignment action and cannot demote the final super administrator.
- Kaikki/Wiktionary import was retired. Provider APIs are the active source path; keys and provider terms must remain environment-specific.
- The approved and implemented schema groups words by language/spelling, separates lexemes by POS/origin entry, and normalizes senses, definitions, pronunciation, examples, forms, and semantic relations. Optional source fields remain JSON. New migration files exist; application database setup remains pending.
- Import identity includes artifact/manifest checksums, adapter version, and scope. Words persist across releases; entries and senses belong to an immutable release. A separate activation step exposes only a ready release. Exact lookup initially preserves case and does not infer inflected-form redirects.

## Migrations and operational state

The old dictionary foundation migration was explicitly rolled back/removed after the provider-first architecture was chosen. The replacement `2026_10_09_110000_create_dictionary_results` migration is pending and has not been applied after rollback. Other environments must be checked separately.

| Domain migration | Local batch/status |
| --- | --- |
| `2026_10_08_000000_create_admins_table` | 2 / Ran |
| `2026_10_08_000001_make_session_user_ids_strings` | 2 / Ran |
| `2026_10_08_160909_create_permission_tables` | 3 / Ran |
| `2026_10_08_170000_limit_models_to_one_role` | 3 / Ran |
| `2026_10_09_000000_create_permission_groups` | 4 / Ran |
| `2026_10_09_110000_create_dictionary_results` | Pending |

The session migration intentionally throws on reversal because UUIDs cannot safely become integers. The dictionary migration also refuses reversal pending an explicit export/retention plan. No fresh/reset/rollback/wipe commands were used. Seed/provisioning state was not inferred from migration status. Neither authorization seeder is automatically called by `DatabaseSeeder`; that starter seeder still creates a sample User, so do not run plain `db:seed` as an authorization setup shortcut.

For a separately authorized local setup, run from the project root (containing `artisan`):

```sh
php artisan migrate:status
php artisan migrate
php artisan db:seed --class=AdminAuthorizationSeeder
```

For an existing roleless Admin, use `php artisan app:assign-admin-role` and select the intended role explicitly. Use `php artisan app:create-admin` only when a new account is intended. These write commands were **not run on the application database** during this audit and are not necessary merely because documentation was added.

## Verification record

The following final checks ran for Stage C from the project root, with DB tests pinned to disposable SQLite databases through `UsesIsolatedDatabase` and PHPUnit configuration. The prior Admin checkpoint was 111 passed / 21 skipped / 757 assertions; it is preserved as historical evidence.

| Check | Result |
| --- | --- |
| Focused dictionary + catalog tests | 28 passed, 228 assertions |
| Full Pest suite | 138 passed, 21 intentionally skipped, 977 assertions (159 total) |
| Pint on changed PHP; full `pint --test` | Passed |
| PHPStan/Larastan level 7, `--memory-limit=1G` | Passed, zero errors; refreshed stale schema-analysis cache |
| `npm run types:check` | Passed |
| `npm run build` | Passed; regenerated Wayfinder helpers |
| Vite Plus formatting/lint on changed frontend files | Passed |
| Browser preview | Real login/database sessions; lookup form, run's noun/verb senses, attribution, relation navigation, case-sensitive missing result; desktop 1366×900 and mobile 390×844 layouts |
| Application database writes | None; preview used a separate `/tmp` SQLite file and temporary account, removed afterward |

The 21 full-suite skips cover intentionally disabled Fortify features. PHPStan needed permission for its local worker socket and a larger memory limit; Herd Lite still warns that its optional Turbo extension cannot load. The build warns that optional `fontaine` is absent; the build succeeds without optimized font fallbacks. No dependency was installed for these warnings.

Browser verification used built assets through a loopback-only temporary server, preserving the owner's existing `public/hot` file and development server. No browser warning/error logs were captured. The test tab, temporary server, account, and database were cleaned up afterward.

Stage A/B source and schema approval are recorded in the ADR/domain design. Stage C adds implementation and focused tests without rebuilding working Admin features. Existing permission-catalog expectations were updated from three groups/eleven permissions to four groups/twelve permissions; role selections remain unchanged. Local documentation links and fixture manifest integrity were checked. No bulk dataset was downloaded and no package was installed.

## Known limitations

- No accessible Git history in this workspace; preservation was based on inspecting current files and making targeted changes.
- SQLite tests do not establish production concurrency safety. Choose the production database and test concurrent demotion/deletion/assignment, lock ordering, and retry behavior on it before deployment.
- Legacy roleless accounts and direct permissions written outside application actions are still technically possible; no automatic data cleanup has been performed.
- Admin reset/verification/two-factor/passkeys/settings remain deferred. Built-in password confirmation routes remain enabled. User settings scaffolding is preserved, not an end-user product/authentication plan.
- Long-lived independently loaded Eloquent relationship instances may need refresh after permission edits. Current named `can()` checks and action refresh behavior are tested.
- Dictionary data coverage, ingest speed, normalized storage size, audio rights, and quotation handling have not been measured against a downloaded dataset.
- Immutable releases retain complete normalized versions; bulk staging, storage/retention measurements, stable cross-release sense alignment, and editorial overrides are deferred. The importer is limited to a tiny local fixture; real Kaikki snapshot compatibility and bulk performance are not established.

## Milestones and next work

1. **Stage A retired:** the earlier Wiktionary/Kaikki source decision and importer were removed from the active application path.
2. **Stage B complete:** owner approved the [14-table design](dictionary-domain-design.md), normalized/JSON boundary, release identity, exact lookup, and transaction rules.
3. **Stage C complete:** migrations/models, attributed tiny fixture, idempotent local importer, exact lookup, protected read-only Admin detail, tests, and [source-to-UI documentation](dictionary-import.md).
4. **Next:** apply the two pending migrations in an intended environment, configure `DICTIONARY_PROVIDER=free_dictionary`, and monitor provider quotas/retention. Add Merriam-Webster as a second adapter only after its key, retention, quota, branding, and commercial-use terms are accepted. A bulk application import remains optional.
5. Later: learner presentation/search, stable sense reconciliation/editorial changes, public API and end-user auth, Next.js website, and React/TypeScript/Vite extension. Ask about material licensing, data ownership, security, architecture, or product changes when they arise.

## Short manual verification checklist

Use disposable data, never delete real accounts for verification.

- Log in and out at `/admin/login`; confirm guests and web-only Users cannot open Admin pages.
- With a super-admin, create a role, select grouped permissions, create an Admin with exactly one role, and inspect search/pagination.
- With an ordinary Admin, check that navigation/actions match its capabilities and direct forbidden requests receive 403/validation errors.
- Change role permissions and verify access changes on the next request; inspect the read-only permission catalog.
- Confirm assigned roles, the protected super role, self-deletion, and final-super demotion/deletion are rejected, including through the assignment command.
- Check create/edit forms, errors, success toasts, delete-dialog cancellation, and small-screen layout. Never type a password into command arguments or logs.
