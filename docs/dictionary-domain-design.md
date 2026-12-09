# Dictionary Data Foundation — Stage B domain design

Status: **Approved by the owner on 2026-10-09; Stage C implemented** after [Wiktionary/Kaikki source approval](adr/001-dictionary-data-source.md). This document records the agreed design. The migration exists but has not been applied to the application database. See [the implementation and operations guide](dictionary-import.md) for code paths, commands, and current limits.

## The main idea

A **word** is a spelling in a language. A **lexeme** is one lexical entry for that word, with its part of speech and origin group. A **sense** is one meaning within that entry. A **definition** is an ordered piece of text explaining that sense. This keeps a noun and a verb with the same spelling separate, and preserves separate origins even when both entries are nouns.

For example, an English lookup for `run` finds one word and can return several entries, including noun and verb entries, each with its own senses, pronunciation, forms, and examples. These are conceptual examples, not imported source records.

The application will own the normalized structure. Wiktextract JSON remains evidence for the import, rather than becoming the application's response format.

## Stage B inspection basis (before implementation)

- Existing `app/Models`, `database/migrations`, `routes/admin.php`, permission catalog, test isolation helper, and database configuration. There is no dictionary implementation to preserve or replace yet.
- SQLite is the current local database. Laravel also configures MySQL/MariaDB/PostgreSQL; no production engine is selected. PHP's `intl` and `mbstring` extensions are available locally. No package installation is proposed.
- Git status/history remain unavailable in this workspace; no new history claims are made.
- The upstream [English extractor types](https://raw.githubusercontent.com/tatuylonen/wiktextract/master/src/wiktextract/extractor/en/type_utils.py) describe optional word-level `senses`, `sounds`, and `forms`; senses contain glosses, examples, and relations. Relations can also occur at entry level. A sound may identify a particular form. Examples have reference/type fields, and sense identifiers are optional lists. The importer must not assume a universal stable entry/sense ID.
- The [extractor README](https://github.com/tatuylonen/wiktextract) and [Kaikki raw download metadata](https://kaikki.org/dictionary/rawdata.html) distinguish the edition language from the entry language. The adapter will select `lang_code=en`. Documentation was inspected; no dataset was downloaded. The actual fixture and its upstream extraction version will be pinned during Stage C.

## Relationship overview

```mermaid
erDiagram
    dictionary_languages ||--o{ dictionary_words : identifies
    dictionary_words ||--o{ dictionary_lexemes : groups
    dictionary_parts_of_speech ||--o{ dictionary_lexemes : classifies
    dictionary_sources ||--o{ dictionary_releases : supplies
    dictionary_releases ||--o{ dictionary_lexemes : contains
    dictionary_lexemes ||--o{ dictionary_senses : contains
    dictionary_senses ||--o{ dictionary_definitions : explains
    dictionary_senses ||--o{ dictionary_examples : illustrates
    dictionary_lexemes ||--o{ dictionary_pronunciations : pronounces
    dictionary_lexemes ||--o{ dictionary_forms : inflects
    dictionary_lexemes ||--o{ dictionary_relations : links
    dictionary_senses o|--o{ dictionary_relations : qualifies
    dictionary_words o|--o{ dictionary_relations : resolves_target
    dictionary_releases ||--o{ dictionary_import_runs : attempted_by
    dictionary_import_runs ||--o{ dictionary_import_errors : records
```

A source also has one nullable `active_release_id` pointer. Lookups use only that release. The diagram omits that reverse pointer for readability. A release is an immutable combination of input, mapping version, scope, and attribution manifest; an import run is one attempt to load it.

## Approved tables and constraints

All 14 tables use the `dictionary_` prefix. Models live under `App\Models\Dictionary` with explicit table names. Use Laravel bigint primary keys and matching foreign keys for dictionary data; Admin UUIDs and User IDs are unchanged. IDs are internal storage identities, not authorization mechanisms.

Use text for definitions, examples, URLs, and origin prose. Bounded codes use strings; SHA-256 keys use 64-character strings. All foreign keys are restrictive on delete in this first slice: there is no dictionary delete/cleanup feature. Child and lookup indexes are explicit, including on SQLite. JSON defaults are set by the importer/model rather than relying on database-specific JSON default syntax.

### Reference data and provenance

| Table | Principal columns | Keys and rules |
| --- | --- | --- |
| `dictionary_languages` | `id`, `code` (32), `name` (128) | Unique `code`; initially only `en`. Preserve upstream codes without assuming every language has a two-letter code. |
| `dictionary_parts_of_speech` | `id`, `code` (64), `name` (128) | Unique `code`; code-defined adapter mapping. Unsupported source POS maps to `unknown` with the original value retained, never silently discarded. |
| `dictionary_sources` | `id`, `key` (64), `name`, `homepage_url`, `default_license_identifier`, `default_license_url`, `default_attribution_text`, nullable `active_release_id` | Unique `key`, initially `wiktionary-en-kaikki`. Active-release FK references `dictionary_releases.id`; activation action verifies the release belongs to this source and is ready. Insert source before its first release; add the reverse FK after both tables exist. |
| `dictionary_releases` | `id`, `source_id`, `release_key`, `artifact_sha256`, `manifest_sha256`, `adapter_version` (64), `scope_key` (64), `artifact_kind` (`fixture`/`snapshot`), `source_url`, nullable `upstream_dump_date`, nullable `extracted_at`, `extractor_version`, `license_identifier`, `license_url`, `attribution_text`, `manifest` JSON, `status` (`staging`/`ready`/`failed`), nullable `ready_at`, nullable `content_sha256`, timestamps | Unique `(source_id, release_key)`; index `(source_id, status)`. License/attribution are frozen copies for this release, so later changes to source defaults cannot relabel old content. Unknown upstream versions are recorded as unknown, not invented. |

`release_key` is a SHA-256 digest of canonical JSON containing the artifact SHA-256, manifest SHA-256, adapter version, and scope. The manifest is a committed, stable description of source pages, extraction provenance, license notices, reviewed example eligibility, and any fixture edits. Runtime timestamps are not part of its identity. `scope_key` identifies the language/filter policy, initially `en-v1`; changing that policy requires a new key/version.

### Dictionary content

| Table | Principal columns | Keys and rules |
| --- | --- | --- |
| `dictionary_words` | `id`, `language_id`, `headword` (255), `headword_hash`, timestamps | Unique `(language_id, headword_hash)`. Hash uses the exact Unicode-normalized spelling. Words survive across releases; their presence alone does not make them visible. |
| `dictionary_lexemes` | `id`, `word_id`, `release_id`, `part_of_speech_id`, `source_record_hash`, `source_line_number`, `source_page_title`, `source_page_url`, nullable `source_pos`, nullable `etymology_key`, nullable `etymology_text`, `raw_payload` JSON, timestamps | Unique `(release_id, source_record_hash)`; index `(word_id, release_id)`. One row per distinct raw entry within the release. Do not constrain word + POS to be unique: homonyms/origin groups would be lost. This row also serves as the source-record/attribution anchor, avoiding a redundant one-to-one source-entry table. |
| `dictionary_senses` | `id`, `lexeme_id`, `position`, `metadata` JSON | Unique `(lexeme_id, position)`; additionally unique `(id, lexeme_id)` for the relation-scope FK below. Ordered positions are local to this immutable entry. Optional upstream sense IDs, labels, and original gloss metadata remain JSON; position is not a permanent sense identity. |
| `dictionary_definitions` | `id`, `sense_id`, `position`, `text` | Unique `(sense_id, position)`. Preserve ordered extracted glosses within their sense. Do not turn every gloss string into a new meaning; multiple glosses can convey context from a nested definition. The UI presents them together in order, not as interchangeable standalone senses. |
| `dictionary_examples` | `id`, `sense_id`, `position`, `text`, `kind` (`usage`/`quotation`/`unknown`), nullable `source_reference`, `publication_status` (`eligible`/`withheld`), nullable `license_identifier`, nullable `license_url`, nullable `attribution_text`, nullable `rights_note`, `metadata` JSON | Unique `(sense_id, position)`. Nullable license/credit fields inherit from the release only when the manifest explicitly permits that. Missing reference data alone is not proof of reuse rights. Only eligible examples appear in normal word detail output. |
| `dictionary_pronunciations` | `id`, `lexeme_id`, `source_path` (255), `notation` (`ipa`/`enpr`), `transcription`, nullable `form_text`, `metadata` JSON | Unique `(lexeme_id, source_path, notation)`. Normalize a sound's available transcription fields; retain form-specific scope. Dialect/usage tags remain metadata initially. No playable audio URL column in the first slice. |
| `dictionary_forms` | `id`, `lexeme_id`, `source_path` (255), `form` (255), `form_hash`, `metadata` JSON | Unique `(lexeme_id, source_path)`; index `form_hash`. A form row records the surface spelling plus grammar tags, e.g. past tense or plural. Same spelling with different grammatical tags may require separate rows. Not every extracted form is an inflection; preserve canonical/alternative labels. |
| `dictionary_relations` | `id`, `lexeme_id`, nullable `sense_id`, `source_path` (255), `kind` (64), `target_language_id`, `target_text` (255), `target_hash`, nullable `target_word_id`, `metadata` JSON | Unique `(lexeme_id, source_path)`; indexes on `sense_id`, `target_word_id`, and `(target_language_id, target_hash)`. Always has source lexeme; nullable sense means the source only supplied an entry-level relation. Composite FK `(sense_id, lexeme_id)` references senses `(id, lexeme_id)` so a relation cannot attach to another entry's sense. |

Relation kinds initially cover `synonym`, `antonym`, `hypernym`, `hyponym`, `related`, `form_of`, and `alternative_of`. Preserve unsupported relations in raw JSON for later mapping. Do not invent inverse links. Resolve a target word only when its exact spelling/language exists in the same candidate release; unresolved targets retain their text. A target word is not a guessed target sense. Entry-level relation hints remain metadata instead of being arbitrarily attached to the first sense.

A raw `form_of` sense links an inflected entry back to its base through `dictionary_relations`; `dictionary_forms` holds forms supplied on a base entry. These are different assertions and are not automatically treated as reciprocal. Missing targets are expected in a tiny fixture and do not fail an otherwise valid import.

### Import operations

| Table | Principal columns | Keys and rules |
| --- | --- | --- |
| `dictionary_import_runs` | `id`, `release_id`, `status` (`running`/`completed`/`failed`), `started_at`, nullable `finished_at`, `records_seen`, `records_inserted`, `records_unchanged`, `records_skipped`, `records_rejected`, nullable `summary`, timestamps | Index `(release_id, started_at)`. Every attempt gets its own run; a replay must not overwrite audit history. Success counts describe committed data; failed transactions must not report rolled-back rows as inserted. |
| `dictionary_import_errors` | `id`, `import_run_id`, nullable `line_number`, nullable `source_record_hash`, `code` (64), `message`, `context` JSON, `created_at` | Index `(import_run_id, line_number)`. Store bounded diagnostics and field paths; no full payload dumps in logs. Multiple errors may describe one rejected record, so error-row count is not rejected-record count. |

For a successful run, `seen = inserted + unchanged + skipped + rejected`, with `rejected = 0`. Non-English records are deliberately skipped; malformed English records are rejected. For a rolled-back run, inserted/unchanged describe no committed work and remain zero; `seen`, skipped/rejected counts and the failure summary describe validation progress, so the success equation does not apply.

## What is normalized, and what remains JSON

| Normalize into columns/tables | Keep in JSON initially | Reason |
| --- | --- | --- |
| Language, spelling identity, POS, lexemes, senses, definitions | Original full entry on lexeme; unused extractor fields | The application queries the former; the latter preserves evidence without dictating the domain model. |
| Example text, provenance/eligibility, pronunciation text and notation | Bold offsets, romanization details, raw qualifiers, dialect/tag arrays | Core display and eligibility need clear fields. Optional presentation metadata can evolve without many small tables. |
| Semantic relation kind, source scope, target spelling/language and optional word link | Upstream sense labels and ambiguous linkage hints | We can query relations without pretending ambiguous hints are foreign keys. |
| Surface forms and their identity | Fine-grained grammatical tags and inflection-template details | First slice displays grammar labels; it does not query a full morphological feature system. |
| Source/release identity, license snapshot, import run/error state | Attribution manifest, extraction version details, bounded error context | Provenance and workflow are queryable; source-specific supporting details remain available. |

Never store all definitions/examples as an opaque `words.data` blob. Conversely, do not create universal tables for every upstream category or tag before a product query needs them. If later features filter by dialect, tense, topic, or usage label, promote those fields into typed relationships with a migration. JSON duplication between `raw_payload` and normalized fields is intentional: raw is immutable evidence; normalized rows are the application's projection.

## Exact lookup and identity rules

1. Normalize both input and source spelling with Unicode NFC and trim outer whitespace. Preserve case, accents, punctuation, and internal spaces. Reject empty/oversized values; never truncate them. The fixture slice's 255-character limit is explicit, and longer source entries become reported errors rather than disappearing.
2. Compute SHA-256 of the normalized UTF-8 spelling, then query by language + hash. Compare the stored spelling exactly before accepting a match; a hash collision fails rather than merging entries. This avoids inheriting MySQL's case/accent-insensitive collation behavior.
3. Restrict lexemes to the source's active release, load their POS, senses, definitions, eligible examples, pronunciations, forms, and relations with bounded eager loading, and include attribution. No N+1 query loop or raw JSON serialization.
4. `run` and `Run` are distinct in this exact first slice. Do not lowercase or stem automatically. Inflected-form lookup is not implicit: `ran` is found only if an entry for `ran` was imported. A base entry listing `ran` as a form does not by itself create a new word entry or a hidden redirect.
5. A word with only inactive-release entries is not found. Unknown spelling returns a clear not-found result. An unresolved relation is shown as text without a broken link.

Dictionary bigint IDs remain internal. Word IDs can remain stable across releases; lexeme, sense, and child IDs are release-specific and must not yet be used for persistent user bookmarks or editorial annotations. Stable sense alignment is a later feature requiring explicit reconciliation, not an array-index trick.

## Repeatable imports and transaction boundaries

The first implementation is deliberately a **tiny local fixture importer**, capped at 1 MiB and 100 nonblank JSONL records. It accepts an explicit local artifact/manifest; it does not fetch URLs or import the full archive. It checks hashes, validates UTF-8 and record shapes, enforces the English filter, and uses code-versioned POS/relation mappings. The upstream JSON is treated as untrusted data, never instructions, SQL, executable templates, or HTML to render directly.

- Create the source/release metadata and a run outside the normalization transaction. A failed attempt must remain observable.
- Acquire the dictionary source row lock (SQLite: reserve the writer with a no-op update) before writing release content. This lock is separate from the Admin authorization lock. Recheck release state after acquiring it. Database unique constraints remain the final duplicate protection.
- For each accepted entry, compute `source_record_hash` from canonical JSON: sort object keys recursively, preserve array order and scalar types, and use a versioned serialization policy. Identical records within the release reuse one lexeme; duplicate lines count as unchanged. Compare canonical content before treating matching hashes as equal.
- In one fixture-size transaction, write words, lexemes, all children, and resolve links after all entries are present. Record positions/JSON paths only as identifiers inside that immutable record. Required missing fields, invalid encodings, malformed selected structures, or broken invariants fail the attempt; valid optional omissions become empty relations, not fabricated values.
- On failure, roll back normalized rows, retain the previous active release, then mark the run/release failed and persist errors outside the failed transaction. A rerun creates a new run and can retry the same failed release. Never change an already-ready release to failed because a replay attempt fails.
- On success, mark the run completed and release ready. Replaying a ready release verifies its identity/integrity and returns unchanged counts without rewriting children. Changing source content, the manifest, scope, or adapter creates a different release.
- Activation is a separate small action/transaction: lock the source, require a ready release owned by that source and a completed error-free import, then change only `active_release_id`. First fixture activation may be explicit through the fixture command on an empty development/test source. A fixture must not silently replace an existing real snapshot; tests must cover that rejection. Application imports/activation are not run by the assistant without task authorization.

This avoids using a changed definition's text or an upstream array position as a cross-release identity. It also makes failed updates invisible to normal readers. The cost is retaining complete normalized versions; large imports will need a measured staging/batch strategy and an explicit retention policy later. The first slice does not implement bulk streaming/resume, automatic schedules, old-release deletion, or editorial overrides.

## Source attribution and safe display

All child rows trace to `lexeme → release → source`; lexemes also retain the original entry page title/URL. Detail output includes the entry URL, Wiktionary contributor credit, Kaikki/Wiktextract extraction credit, release/dump information, license link, and a transformation notice. Original titles must be preserved even when display spelling is normalized. Revision IDs are stored only when known; never claim a live page URL points at the exact imported revision.

Examples inherit default text licensing only when the fixture manifest explicitly marks the material eligible. Unresolved quotations are withheld from the detail payload; their rights can be reviewed separately later. Source approval does not resolve every quotation/media item. Keep audio filenames/URLs and their source metadata only in raw payload for this slice; do not play, download, proxy, or redistribute audio. Text is rendered escaped, and links use validated or constructed HTTPS source URLs rather than arbitrary raw HTML.

## Stage C implementation and acceptance checks

The approved Stage C scope includes new migrations/models for these tables, a local fixture command, a small Kaikki adapter/import action, and an exact lookup service returning an explicit presentation object. Keep validation outside controllers and scalar model fields separate from child collections. A committed fixture manifest provides source credit, checksum, versions, and notes on every modification; it must not misrepresent handcrafted test data as an untouched Kaikki dump.

Add a read-only Admin lookup/detail page at `GET /admin/dictionary/lookup?language=en&word=run`. With no query it shows the lookup form; invalid input gets validation errors, missing entries get a clear not-found state. Protect it with `auth:admin`, a resource policy, and the new code-defined `dictionary.view` capability in a Dictionary group. An idempotent authorization seeder can add this permission without changing any role's selections. Super-admin access continues through Gate. No public API/authentication changes are included in this first slice; document the service-to-Inertia flow and the future API boundary.

Tests must cover:

- Fixture imported twice: same words/lexemes/children and IDs, a new audit run, no duplicate relations; duplicate lines are harmless.
- Multiple POS/origin groups/senses, ordered glosses, missing optional values, IPA/form-specific scope, inflections, unresolved links, and entry-versus-sense relation scope.
- A later invalid record rolls back the fixture's normalized writes while errors persist; failed/partial releases never replace active content.
- A changed artifact or adapter makes a new release; activation exposes one ready release only; a fixture cannot replace a real snapshot automatically.
- Exact case/Unicode spelling and language behavior, inactive-only words, unknown words, and source attribution in the returned data.
- Guest/web User isolation, ordinary Admin without/with `dictionary.view`, super-admin access, and no write endpoints or direct Admin permission assignments.
- Database uniqueness, foreign keys, invalid relation scope, run counters, manifest/checksum mismatch, input limits, and withheld example/audio omission.

Stage C verification uses isolated databases, focused/full Pest, Pint, PHPStan, TypeScript, the frontend build, and desktop/mobile browser checks. Current results are recorded in [project status](project-status.md).

## Approval and implementation notes

The owner approved **14 normalized/provenance tables, integer dictionary IDs, immutable release-scoped lexical entries, exact case-preserving lookup, and JSON for optional source metadata** on 2026-10-09. That approved the fixture vertical slice, not application database writes.

Implementation adds `dictionary_releases.content_sha256` to verify the stored projection/provenance before ready replay or activation. The new migration refuses reversal; an explicit export/retention plan is required before removing dictionary storage. Same-language relation mapping, field limits, preflight errors, and the deliberately handcrafted fixture are documented in the [operations guide](dictionary-import.md).
