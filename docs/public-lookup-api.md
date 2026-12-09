# Public dictionary lookup

2026-10-10: public lookup now uses live Merriam-Webster requests, approved by the owner for the free English-learning extension. The single-word fixture remains for isolated tests only.

## Provider and storage policy

`GET /api/v1/dictionary/lookup` resolves the existing `LookupWord` → `ProviderLookup` → `MerriamWebsterProvider` flow. Its contextual binding sets `persist: false`: it neither reads permanent dictionary records nor writes new ones. Responses use `Cache-Control: no-store`; the popup also requests no-store. Admin lookup retains its existing database-first behavior. No records were deleted or migrated.

The product and server-side key come from `MERRIAM_WEBSTER_PRODUCT` (`learners` or `intermediate`) and its corresponding existing key setting. Missing keys return a safe 503. Keys never enter the extension. A short-definition fallback handles entries without detailed definition sequences.

The [terms](https://dictionaryapi.com/info/terms-of-service) allow qualifying non-commercial applications subject to 1,000 queries/day/reference and at most two reference works. Permanent retention rights remain unresolved; live access is the agreed interim approach. This does not settle the retention of historical Admin records. There is no global daily quota enforcement yet: the per-IP limiter is not a replacement for monitoring provider usage, including Admin requests.

The popup displays the unmodified official logo at 50×50 and the full source name, with source and terms links. [Brand guidelines](https://dictionaryapi.com/info/branding-guidelines) require the logo, not only a name. The bundled logo was obtained from their official branding page and remains their trademark.

## Flow and contract

Validation uses the existing Unicode NFC and whitespace normalizer; case is preserved. Language is trimmed/lowercased and only `en` is accepted. Public searches call the selected Merriam-Webster product live. The shared persistence-enabled path remains tested with our original CC0 fixture; no second storage system was added.

The public projection allowlists fields from normalized data; it never returns model attributes, secrets, or raw provider bodies. The response shape remains unchanged. This example uses our original test fixture, not Merriam-Webster text:

```json
{"data":{"word":"hello","language":"en","origin":"local","meanings":[{"part_of_speech":"interjection","senses":[{"definitions":["A friendly word used to greet someone or begin a conversation."],"examples":[{"text":"Hello, Mira! Shall we read together?","attribution":"Lito demo dictionary","license":"CC0-1.0","license_url":"https://creativecommons.org/publicdomain/zero/1.0/"}]}],"pronunciations":[{"text":"/həˈloʊ/","notation":"ipa","audio_url":null}]}],"source":{"name":"Lito demo dictionary","url":"https://creativecommons.org/publicdomain/zero/1.0/","attribution":"Original Lito demonstration content, dedicated to CC0-1.0.","license":"CC0-1.0","license_url":"https://creativecommons.org/publicdomain/zero/1.0/"}}}
```

`origin` is always `provider` for the current live public service. The shared contract still supports `local` for persistence-enabled use. It describes the retrieval path; source credit stays identical. Examples/pronunciations are lists, and absent audio is null. Current external adapters do not retain audio, and Merriam's adapter now supplies headword pronunciation text (`ipa`, `mw`, or `wod`) and provider-authored examples attached to each sense; external quotations with `aq` remain excluded. The preview does not invent missing data; audio support is a response field and popup capability pending licensed media.

404 returns `error.code=not_found`; 503 returns `provider_unavailable`; 429 returns `rate_limited`. Invalid input returns Laravel's 422 `message`/`errors` validation envelope. Requests are limited to 30 per minute per IP. Use the correct trusted-proxy configuration when deployed; shared IPs share a quota. This API uses the stateless API middleware group, not Admin cookies or sessions. The popup requests `credentials: omit` and needs only its API host permission, with no broad CORS relaxation.

Run `php artisan test tests/Feature/Dictionary --compact` using the isolated test setup. No application migrations, seeds or external API requests are needed by tests. The live public lookup does not require dictionary result storage. No application migration was run.

## Website integration — 2026-10-14

The first public website is `../../web/`. Both server rendering and browser RTK Query call this exact endpoint. Laravel remains the only provider client. Server fetch uses `LARAVEL_API_URL`; browser requests use build-time `NEXT_PUBLIC_LARAVEL_API_URL`, both set to an API root such as `http://localhost:8000/api/v1`. Requests omit cookies and use `cache: no-store`; responses are not statically generated, persisted to browser storage, or re-fetched just for hydration.

Runtime `php artisan config:show cors` confirms inherited Laravel CORS: `api/*`, all origins/methods/headers, credentials false. No application CORS override is needed for anonymous GET requests. Sanctum is deferred until end-user authentication work; then configure explicit trusted frontend origins, credentialed CORS, stateful domains, shared cookie domain/HTTPS, CSRF bootstrap, and `web` User auth separately from Admin.

Server requests currently share the Next server IP's 30/minute quota. Do not blindly trust forwarded client headers. Before production, configure trusted ingress/proxy handling and provider-wide quota monitoring; there is still no daily budget enforcement. Confirm provider website/deployment terms before publishing. This local implementation does not authorize a new license, permanent retention or deployment.
