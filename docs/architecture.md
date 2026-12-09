# Lito Dictionary architecture

Last audited: 2026-10-18. The workspace root is `lito-dictionary/`; this document lives in `backend/docs/`. Laravel commands run from `backend/`; website commands run from `web/`. References to backend files below are relative to `backend/`. See [project status](project-status.md) for verification and [the public API contract](public-lookup-api.md) for current dictionary behavior. Older ADRs/domain designs describe historical work and proposals, not an active importer.

## User account backend — 2026-10-18

The approved User backend now has password/passkey authentication, verification/reset, Sanctum cookies and scoped PATs, private vocabulary/examples/history, and cleanup. User remains integer-ID/default-web; Admin remains UUID/admin and dashboard-only. Read [the User API guide](user-api.md) for the implemented routes, cookie/CSRF flow, revocation, environment settings and pending migrations. The Next.js site now includes account, saved vocabulary, personal examples and history screens; the extension remains anonymous. See [web integration](../../web/README.md).

Cookie requests use the web guard and a versioned User session. Private bearer requests use Sanctum with the users provider, expiry and ability checks. An explicit User-type check runs before ownership policies, preserving separation from the Admin Gate override. User passkeys use a fixed User/web package configuration independent of Admin Fortify. Legacy User settings use the same account security actions.

Saved vocabulary is a user-created word/language bookmark, not a cached dictionary definition. Examples belong to that bookmark and remain private. Search recording is a separate authenticated API; public lookup and SEO rendering have no personal side effects. Thirty-day read expiry does not depend on the minute cleanup job being available. No private data is added to the shared dictionary.

The three application migrations remain pending; tests use isolated databases. Local development uses localhost, while production cookie/domain/RP and database-engine decisions remain open. Later historical references below to future User auth are superseded by this section.

## Application boundaries

| Surface | Technology | Identity | State |
| --- | --- | --- | --- |
| Backend and Admin dashboard | Laravel 13; React 19 + Inertia 3 | UUID `Admin`, `admin` session guard | Implemented in this project |
| Public website | Next.js App Router, TypeScript, Tailwind v4, shadcn/ui, Redux Toolkit | Anonymous lookup plus Sanctum cookies with integer `User`/`web` guard | Public and account screens in `../web/` |
| Browser extension | React, TypeScript, Vite | Anonymous public lookup | Implemented separately in `../extension/` |
| Dictionary storage and lookup | Laravel-owned provider adapters; Admin saved results | Public stateless lookup; Admin guarded lookup | Public live Merriam-Webster; Admin database-first |

An Admin operates the product. A User uses the dictionary. Keeping separate models, providers, and guards means a matching User email/password does not grant dashboard access. This separation also lets end-user authentication evolve without changing staff authentication.

`config/auth.php` keeps `web` as the default session guard, backed by the `users` provider and `App\Models\User`. The `admin` guard uses the `admins` provider and `App\Models\Admin`. A **model** represents an account, a **provider** loads it from storage, and a **guard** maintains authentication for a request/session. Admin extends Laravel's Authenticatable model to implement its account-authentication contract.

## Admin request and authentication flow

1. A request enters Laravel through `public/index.php` and the application configured in `bootstrap/app.php`.
2. Globally prepended `UseAdminGuard` selects `admin` for `/admin` and `/admin/*` before the Guard binding or database session handler is resolved. It restores the previous guard in `finally`, after the nested middleware has saved the session.
3. Web middleware reads cookies, starts the session, and supplies CSRF protection. Fortify is configured with guard `admin`, prefix `admin`, and home `/admin/dashboard` in `config/fortify.php`.
4. `GET /admin/login` renders `auth/login`. Fortify handles `POST /admin/login` using its provider, throttling, remember-me support, and session regeneration. No custom User authentication callback is registered. Successful login redirects to the Admin dashboard. Fortify handles logout, invalidates the session, and redirects to `/admin/login`.
5. Dashboard and management routes require `auth:admin`. Management requests additionally go through Form Requests, Gate/policies, and shared mutation actions.
6. Controllers render an Inertia page with props. `HandleInertiaRequests` shares the current identity, guard, and an explicit twelve-ability capability map. React resolves pages under `resources/js/pages`; layouts and components live beside them. Wayfinder generates typed route helpers from Laravel routes.

The installed database session handler resolves `Illuminate\Contracts\Auth\Guard` to populate `sessions.user_id`. Selecting the guard after session handling starts would risk writing the wrong account identifier. The column is a nullable string supporting Admin UUIDs, User integer IDs serialized as strings, and guests. It has no account foreign key. The ID metadata does not identify the account type by itself; guard-specific session authentication remains authoritative.

Public Admin registration, password reset, verification, two-factor, and passkeys are disabled. Password confirmation remains a built-in Fortify route. User settings scaffolding remains on web routes and is hidden from Admin navigation; it has not been migrated into Admin settings. The application has no implemented public end-user signup/login product yet.

## RBAC and data integrity

Spatie Laravel Permission 8.3.0 is configured in `config/permission.php`. Admin uses `HasRoles` and explicitly selects guard `admin`; User does not use the trait. Roles and permissions have integer IDs; account pivots have UUID-compatible model IDs. Teams are disabled.

| Storage | Purpose |
| --- | --- |
| `roles`, `permissions` | Guard-scoped role and permission names |
| `role_has_permissions` | Permissions granted to each role |
| `model_has_roles` | Polymorphic account-to-role assignment; unique `(model_type, model_id)` |
| `model_has_permissions` | Package direct-permission storage; application flows must leave it empty for Admins |
| `permission_groups`, `permissions.permission_group_id` | Group the code-defined permission catalog for display |

The database constraint enforces **at most one** role. Provisioning creates the Admin and its one role assignment in a transaction, so a failed assignment cannot leave a new roleless account. It does not retroactively fix legacy accounts. `AssignAdminRole` replaces assignments through `syncRoles([$role])` and reloads role/permission relationships. Independent Eloquent instances are snapshots and may still require refresh after a mutation.

`AdminPermissionCatalog` defines twelve abilities across Dictionary, Admin Management, Role Management, and Permission Catalog. `AdminAuthorizationSeeder` idempotently ensures groups, permissions, and the `super-admin` role, and clears Spatie's cache. It does not reset selected role permissions or provision accounts. Neither authorization seeder runs automatically from `DatabaseSeeder`.

Policies determine ordinary access through `can()`/Gate. `AppServiceProvider` grants an Admin-only Gate override to `super-admin`; other accounts return `null` and continue normal authorization. Therefore, the super role does not need explicit permission rows for every ability.

Business protections are enforced inside `ManageAdmins`, `ManageRoles`, and `AssignAdminRole`, even for super administrators. They prohibit self-deletion, final-super deletion/demotion, protected-role renaming/deletion, deletion of assigned roles, and unauthorized privilege grants. Editing account details and assigning roles have separate checks; role names and permission changes also have separate checks. Form Requests reject extra submitted fields, including direct Admin permissions and password edits.

`AdminMutations::transaction` locks the stable `super-admin` role row before checking authorization state. SQLite uses a no-op write to reserve its writer; engines with row locks use `FOR UPDATE`. Bootstrap must ensure the super role exists. All relevant application mutations must use this shared path; arbitrary SQL or package calls do not inherit these protections. Production concurrency tests are still required on the selected engine, including simultaneous demotions/deletions and lock retry behavior.

The two interactive Artisan commands are trusted local provisioning tools. They select admin-guard roles explicitly and delegate to `AssignAdminRole`; the role-replacement command also requires confirmation and cannot demote the final super. They are not HTTP authorization bypass endpoints. Passwords use hidden input and Admin's hashed cast.

## Current dictionary request flow

```mermaid
flowchart LR
    Search[Browser search / RTK Query] --> API[Laravel public lookup API]
    Word[Next.js Server Component word page] --> API
    API --> Lookup[LookupWord / ProviderLookup persist false]
    Lookup --> MW[Merriam-Webster adapter]
    MW --> Projection[Normalized presentation contract]
    Projection --> API
    Admin[Admin Inertia lookup] --> Saved[ProviderLookup with persistence]
    Saved --> DB[dictionary_results]
    Saved --> Provider[Configured provider adapter]
```

The public route is `GET /api/v1/dictionary/lookup?word=...&language=en`. It validates input with `LookupRequest`, uses the controller's contextual non-persisting binding, and projects only public fields. It does not read or write permanent dictionary entries. It uses no session or authentication cookies. Responses are no-store and limited to 30/minute/IP. Kaikki ingestion and normalized domain storage described by earlier documents are retired from the active path; there is no current durable-release fallback.

The shared Merriam adapter extracts display headwords, sense definitions, provider-authored examples and headword pronunciation text. It preserves attribution and omits audio and external attributed quotations. Existing Admin saved entries are unchanged; newly fetched Admin entries also use this shared adapter. Admin lookup still checks its saved provider/language/exact-spelling result before calling its configured provider. Public lookup is explicitly bound to Merriam-Webster regardless of that Admin provider setting.

The website uses server-only `LARAVEL_API_URL` for initial word HTML and `NEXT_PUBLIC_LARAVEL_API_URL` for interactive browser search. Both target the same Laravel API root. It performs no provider normalization or direct upstream requests. Zod validates the complete nested response contract; TypeScript models are inferred from it. Definitions, examples, pronunciation and attribution render as Server Components; search and retry are small Client Components. RTK Query is used only for browser search with a per-mounted-provider store and no persisted cache. Detail navigation does not duplicate the server lookup with a client query. React `cache()` deduplicates metadata/page calls within one render, while all network requests remain no-store.

CORS currently comes from Laravel framework defaults (`api/*`, wildcard origins, credentials false). Server calls work independently of CORS; anonymous browser calls omit credentials. Sanctum cookie authentication is the approved future website direction, deferred until end-user auth implementation. Admin guards and Fortify remain untouched. Deployment must address the shared Next server IP rate limit, trusted proxies, provider-wide quota monitoring and website licensing review. No authentication, deployment, migration or permanent public-data storage was added.

See [website setup and verification](../../web/README.md).
