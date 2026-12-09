# ADR 002: Provider-backed, cache-first dictionary lookup

Status: **Proposed**. Prepared 2026-10-09 after the owner reported that the large Kaikki archive could not be extracted and preferred switchable APIs.

## Decision

Use a provider-neutral lookup boundary instead of requiring a complete local dictionary import. The application asks the local cache first. On a miss, a selected provider is called, its response is mapped into Lito's presentation contract, and only fields that the provider's terms permit us to retain are stored. The backend now uses this provider path by default; a durable release remains a fallback for provider misses/errors and can be selected explicitly with `DICTIONARY_LOOKUP_MODE=durable`.

```text
request -> exact local cache -> selected provider -> adapter -> terms-aware cache -> same response shape
```

Provider adapters implement `lookup(word, language): ProviderResult`. They must not leak provider JSON into controllers or React. A result carries its source key, attribution, terms URL, fetched time, expiry/retention policy, and normalized entries. Source-specific response JSON is retained only when the provider permits it.

The existing normalized tables remain useful for licensed, durable dictionary content and future imports. API cache records are separate from curated release tables. A provider response is never silently promoted to a Wiktionary release.

## Initial providers

Free Dictionary API documents `https://api.dictionaryapi.dev/api/v2/entries/en/{word}`. Its response includes definitions, parts of speech, examples, phonetics/audio URLs, synonyms, and antonyms. It is the first proposed adapter, with attribution and a short cache until retention terms are verified.

Merriam-Webster's official endpoint is product-specific, such as `https://www.dictionaryapi.com/api/v3/references/collegiate/json/{word}?key=...`. It requires a key. Official information describes 1,000 queries per key per day, two keys after registration, logo/brand requirements, and commercial/licensing conditions. A Merriam adapter must never hard-code a key, expose it to React, persist raw responses by default, or redistribute audio.

Select the provider through configuration, for example `DICTIONARY_PROVIDER=free_dictionary` or `merriam_webster`. Provider outages must not erase an existing cache entry or active release.

## Storage policy

Use a separate `dictionary_results` table with language, normalized lookup, provider, status, fetched/expiry times, attribution, terms URL, normalized response, and an optional provider response hash. Store provider-specific retention as `persistent`, `ttl`, or `none`.

The default policy is short-lived cache for both proposed APIs until the deployment's terms are reviewed. Wiktionary/Kaikki durable releases remain available when licensed snapshots or approved fixtures are used. Cache keys include provider, language, exact normalized spelling, and provider-version identity. Negative results expire sooner. Errors are recorded without replacing a good cached result.

## Consequences and next milestone

This avoids a multi-gigabyte archive download and allows provider changes without changing Admin or future clients. It introduces quotas, latency, outages, response-quality differences, and licensing/retention work. An API cache is not a curated, versioned corpus.

Next: add the provider contract, configuration, Free Dictionary adapter, separate cache migration/model, normalization tests with local fixtures, cache hit/miss tests, timeout/error fallback, and a provider-neutral lookup service. Add Merriam-Webster after its key and retention/branding terms are accepted for the deployment.
