# User API — backend implementation

Implemented locally on 2026-10-18 after explicit approval of the account proposal. Laravel commands below run from `backend/`. The backend milestone was followed by Next.js account integration on the same date. No extension account features, production deployment, or application database migration was performed. See [web setup](../../web/README.md).

## Local configuration and activation

Use `http://localhost:3000` for Next.js and `http://localhost:8000` for Laravel. Use the same hostname consistently; `127.0.0.1` and `localhost` are different cookie/passkey contexts. Defaults and examples are in [user account config](../config/user-accounts.php) and [.env.example](../.env.example).

- `USER_FRONTEND_URL`: frontend base used for password-reset and verification links.
- `USER_FRONTEND_ORIGINS`: comma-separated exact origins for credentialed private CORS and passkey ceremonies, default `http://localhost:3000`.
- `SANCTUM_STATEFUL_DOMAINS`: frontend/API hosts with ports and without schemes; the example is `localhost:3000,localhost:8000`.
- `USER_PASSKEY_RP_ID`: hostname only, default `localhost`.
- Existing `PASSKEYS_USER_HANDLE_SECRET` (or effective APP_KEY fallback) must stay stable across key rotation. Do not copy or log it.
- Production needs HTTPS/Secure cookies, explicit origins and reviewed cookie/domain separation from Admin. Localhost shares a browser cookie context across ports: invalidating that shared session can also sign out Admin.

Three new migration files are prepared and exercised only through the isolated test trait:

1. `2026_10_18_000000_create_personal_access_tokens_table.php` — Sanctum schema.
2. `2026_10_18_000001_add_user_auth_version.php` — integer revocation generation, existing Users preserved.
3. `2026_10_18_000002_create_user_dictionary_tables.php` — vocabulary, personal examples, search history.

They must be applied through the normal migration process in the intended environment before enabling these APIs. No application migrations, resets, seeds, or account changes were run. Existing passkey and session tables are reused. Laravel Sanctum 4.3.3 is the only dependency added; the existing framework/Fortify/Spatie versions remain locked.

## Browser and extension request flows

Browser: `GET /sanctum/csrf-cookie` with credentials → password/passkey login with credentials and `X-XSRF-TOKEN` → private APIs with cookies. Read the XSRF cookie; never read the HttpOnly session cookie. Laravel's CSRF middleware protects cookie mutations. API failures return JSON, never an Admin login page.

Private resource routes accept Sanctum cookies or scoped bearer tokens. Account mutations, passkey management, token issuance/listing, and recent authentication require a real User website session. The extension cannot mint another token or enroll a passkey. It can revoke its current token, even after its email becomes unverified. Token secrets are returned once and stored hashed.

Public dictionary lookup keeps its existing anonymous, non-persisting contract and wildcard, credential-free CORS. Private CORS allows only configured frontend origins with credentials. Guards and User type checks precede policies, so an Admin super-user override cannot authorize User resources. No Admin routes or authentication pipeline were replaced.

All private account/auth responses, including errors, have `Cache-Control: private, no-store`. The Next.js private RTK Query client clears private caches on session changes, avoids persistent storage, and remains separate from public lookup. Public Server Components must continue fetching without User cookies. Private account screens fetch only in the browser.

## Routes and payloads

See [routes/user.php](../routes/user.php) for authoritative methods and names. Prefix every route below with `/api/v1`.

| Area | Routes and accepted inputs |
| --- | --- |
| Password auth | `POST /auth/register`: name, email, password, password_confirmation. `POST /auth/login`: email, password, optional remember. `POST /auth/logout`; `POST /auth/logout-all` (recent auth). Minimum new password length is 12. |
| Recovery | `POST /auth/forgot-password`: email, generic response for known/unknown accounts. `POST /auth/reset-password`: email, token, password, password_confirmation. User broker expiry is 60 minutes. |
| Verification | `POST /auth/email/verification-notification`; `GET /auth/email/verify/{id}/{hash}` with the complete unmodified signed URL and matching authenticated User. Expiry is 60 minutes. |
| Profile | `GET /me`; `PATCH /me`: name and/or email. Email changes require recent auth, clear verification, revoke tokens/older sessions, and notify the old address. `PUT /me/password`: password and password_confirmation; `DELETE /me`: recent auth. |
| Recent auth | `POST /auth/reauthenticate/password`: password; or the passkey confirmation ceremony below. Valid for ten minutes and scoped to the User session/version. Admin password confirmation does not satisfy it. |
| Passkeys | `POST /auth/passkeys/login/options`, then `POST /auth/passkeys/login` with credential and optional remember. Confirmation: `POST /auth/reauthenticate/passkey/options`, then `POST /auth/reauthenticate/passkey` with credential. Enrollment: `POST /me/passkeys/options`, then `POST /me/passkeys` with name and credential. `GET /me/passkeys`; `PATCH /me/passkeys/{id}` with name; `DELETE /me/passkeys/{id}`. Enrollment and modifications require verified email/recent auth. |
| Tokens | `GET /me/tokens`; `POST /me/tokens` with name and abilities (verified/recent-auth cookie); `DELETE /me/tokens/{id}`; `DELETE /auth/token` revokes the currently presented bearer token. Default expiry 30 days, at most ten unexpired tokens. |
| Vocabulary | `GET /me/vocabulary`, `GET /me/vocabulary/{id}`, `POST /me/vocabulary` with word and optional language=en, `DELETE /me/vocabulary/{id}`. First save returns 201, duplicate returns 200. No provider call or snapshot is made. |
| Examples | `GET`, `POST /me/vocabulary/{id}/examples`; `PATCH`, `DELETE /me/vocabulary/{id}/examples/{example}`. Create/update accepts only text, up to 2,000 characters. Parent and child ownership are checked. |
| History | `GET`, `POST`, `DELETE /me/history`; `DELETE /me/history/{id}`. POST accepts word, optional language=en, client_event_id UUID. Server assigns the retention timestamps; clients cannot backdate/extend them. |

Allowed token abilities: `profile:read`, `vocabulary:read`, `vocabulary:write`, `examples:read`, `examples:write`, `history:read`, `history:write`. No wildcard issuance. Read/write scopes are checked independently of resource ownership. Verified email is required for private dictionary resources and bearer profile reads. Unverified cookie sessions can inspect/correct their own account, verify, recover, and log out; protected deletion requires recent authentication.

Resources use `{data: ...}`. Paginated vocabulary/examples/history collections include Laravel cursor links/meta; optional `per_page` is 1–50 (default 20) and `cursor` is opaque. Errors use Laravel JSON `{message, errors?}` with 401 unauthenticated, 403 verification/ability/reauth restrictions, 404 for inaccessible owned resources, 409 event/word identity conflicts, 419 CSRF failure, 422 validation, and 429 throttling. This does not change the public dictionary error envelope. Unknown create/update fields are rejected.

Passkey options return `{data: publicKeyOptions}`. Browser WebAuthn clients convert base64url fields to/from ArrayBuffers. Challenges are session/User/purpose-bound, expire after five minutes, and use an atomic cache marker to prevent concurrent replay; malformed submissions consume them. Reuse Laravel's WebAuthn actions, not custom cryptography. Existing credential identifier column capacity remains enforced; production length/collation audit is pending.

## Data ownership and lifecycle

Vocabulary identity is User/language/exact normalized query hash. Existing NFC/case-preserving normalization is reused. There is no Word/Sense FK because the only active dictionary storage model is `DictionaryResult`. Save provider-only or unavailable words as bookmarks; fetch definitions via the existing anonymous lookup when needed. The optional private definition convenience route from the proposal was not added. No provider-derived definitions, quotations, examples, or audio are stored in private resources.

Examples are personal plain text. Clients must render them as text, not HTML. Removing vocabulary cascades examples; history remains independent. Deleting a User cascades vocabulary/examples/history/passkeys and explicitly revokes polymorphic tokens and reset tokens in the account transaction. Shared session rows are not deleted using ambiguous user_id metadata; missing User identities/version checks prevent authentication, with normal session expiry removing residual session payloads.

Password reset/change and logout-all revoke PATs, rotate remember tokens, and increment `auth_version`. Password changes/reset force reauthentication; email change retains the current restricted session until verification. Ordinary recovery preserves passkeys. Old sessions without the new version snapshot must log in again. Legacy User settings share these security actions and version checks, rather than bypassing them.

History represents deliberate authenticated submissions only. Public rendering, keystrokes, prefetch, provider requests, and anonymous searches do not create history. A retry UUID deduplicates while its row exists, without changing its timestamps. Different content under the same retained UUID is a 409. After a row is deleted/pruned, the server intentionally retains no tombstone; a later submission of that UUID is a new event. Clients must not replay their old offline queue after the retention window or a clear-history action.

Expired events are hidden at the exact 30-day boundary independently of cleanup availability. `users:prune-search-history` deletes in 1,000-row batches each minute. Also scheduled: `auth:clear-resets` hourly and `sanctum:prune-expired --hours=24` daily. Production must run Laravel's scheduler and use a shared atomic cache for multi-server scheduling and passkey replay markers. Monitor scheduler failures without logging searches. Backup expiry, restore-time pruning, infrastructure query/body log redaction, and physical-deletion SLA remain operational decisions.

## Verification and remaining work

Automated tests use SQLite `:memory:` through `UsesIsolatedDatabase`, real database-session cookies, fake notifications, and no live dictionary providers. An ephemeral software authenticator generates/signs registration/assertion data and exercises the installed WebAuthn cryptography; it is not a mocked verifier. Browser hardware/platform passkey UX remains to be tested when the frontend exists. SQLite does not establish production concurrency/collation behavior.

Final verification results are recorded in [project status](project-status.md). Next.js now implements registration/login/reset/verification/passkey screens and notification navigation. Verification notifications wrap the exact signed backend URL in the website `/verify-email?verification=…` route; the page validates the destination and requires an explicit verify action from the matching session. Reset links target `/reset-password`. Production origins/cookies, mail delivery, account recovery policy, database engine validation, and operational retention remain prerequisites for deployment.
