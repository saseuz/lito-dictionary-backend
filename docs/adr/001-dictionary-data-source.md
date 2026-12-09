# ADR 001: Primary English dictionary data source

- Status: **Accepted — owner approved Wiktionary/Kaikki on 2026-10-09**
- Researched: 2026-10-09
- Decision scope: source and licensing approach only; no approved schema or bulk import

## Accepted decision

Use English entries from **Wiktionary, extracted by Wiktextract and distributed through Kaikki's maintained raw JSONL export**, as Lito's primary dictionary source. Filter records by `lang_code = en`; the English-language Wiktionary edition contains many other languages too. Pin a dump date, extraction version, and checksum before eventual ingestion.

This is an engineering recommendation: its breadth of parts of speech, pronunciation metadata, inflections, usage labels, and examples fits a learner dictionary better than a primarily semantic network. It still needs content filtering and quality checks; it is not a curated graded learner dictionary. The [extractor documentation](https://github.com/tatuylonen/wiktextract) describes the available fields and their optional nature.

Use the CC BY-SA 4.0 reuse path for eligible text, with source attribution and modification notices. Treat audio and externally quoted examples separately. Do not assume that the extractor's software license licenses its output, or that every linked media file has the text license. [Wikimedia reuse terms](https://foundation.wikimedia.org/wiki/Policy:Terms_of_Use#7._Licensing_of_Content) explain these distinctions.

If share-alike content obligations do not fit the product, **Open English WordNet** is the recommended alternative, accepting narrower dictionary coverage. Keep it as a possible later semantic enrichment source rather than combining datasets in the first import.

## Comparison

Coverage means the field exists in the source, not that every word has it. Import complexity and learner suitability below are our assessment, not upstream guarantees.

| Area | Wiktionary / Kaikki raw | Princeton WordNet | Open English WordNet (OEWN) | GCIDE |
| --- | --- | --- | --- | --- |
| License / attribution | Text generally CC BY-SA 4.0; preserve page attribution, license, changes, and exceptions | WordNet license: preserve copyright, license/disclaimer; no Princeton endorsement | CC BY 4.0 plus underlying Princeton notices; credit both projects | GPL-3.0-or-later for the distributed corpus; retain notices and source obligations |
| Definitions | Many senses and usage labels; uneven depth | Short concept glosses | Updated concept glosses | Traditional, often historical definitions |
| Parts of speech | Broad coverage, including function words and phrases | Nouns, verbs, adjectives, adverbs | Same core four categories | Traditional dictionary POS tags |
| Phonetics / audio | IPA and dialect labels; audio URLs where available; per-file rights needed | No general pronunciation/audio layer in the core database | Some pronunciations; not a verified comprehensive audio collection | Older pronunciation notation; incomplete; no bundled audio established |
| Examples | Usage examples and quotations; distinguish their origins | Short examples attached to some concepts | Examples plus source metadata support | Literary quotations and usage text, often old |
| Synonyms / antonyms | Links may be entry-level or sense-level; variable completeness | Strong sense/concept relations | Strong maintained semantic relations | Synonym text; less structured semantic linking |
| Inflections | Tagged forms and form-of links; not always complete | Base forms plus morphology rules/exception lists | Forms supported; not a complete inflection paradigm resource | Forms embedded in dictionary markup, not a uniform paradigm model |
| Import complexity | Medium/high: stream JSONL, filter language, preserve ambiguity/labels and changing sense identity | Medium: parse legacy data/index files and graph links | Medium: streaming WN-LMF/XML or JSON; resolve synset links | High relative to size: legacy SGML-like tags and character conventions |
| Update strategy | Versioned snapshots; upstream refreshes regularly | Frozen upstream; pin release | Tagged releases, historically annual | Infrequent release snapshots |
| Learner suitability | Best breadth; requires ranking/filtering and missing-data handling | Good related-word enrichment, weak standalone learner coverage | Good smaller alternative or enrichment layer | Poor modern default; potentially useful historical supplement |

Field evidence: [Wiktextract](https://github.com/tatuylonen/wiktextract), [Princeton's structure overview](https://wordnet.princeton.edu/), [WordNet morphology](https://wordnet.princeton.edu/documentation/morphy7wn), [OEWN serializer/form model](https://github.com/globalwordnet/english-wordnet/blob/main/scripts/wordnet.py), [Global WordNet format](https://globalwordnet.github.io/schemas/), and [GCIDE's upstream README, reproduced in its Git mirror](https://github.com/GitMirroring/gcide). OEWN is a maintained derivative of Princeton WordNet; GCIDE is included as a fourth candidate with a substantially different historical base.

## Size and release evidence

Sizes below are publisher-listed download sizes, not projected database sizes. They are time-specific and not directly comparable measures of vocabulary.

| Source | Observed size / release | Import implication |
| --- | --- | --- |
| Kaikki raw English-language edition | 23.9 GB JSONL / 2.8 GB gzip, covering many languages; dump 2026-09-02, extraction 2026-10-03 | Stream and filter; English-only raw size is not published on this page |
| Kaikki old English-only postprocessed export | 3.1 GB; site lists 1,390,507 distinct word forms | This export is **deprecated**, so do not build the importer around it; word forms are not lemma counts |
| Princeton WordNet 3.0 reference statistics | 117,659 synsets; 206,941 word-sense pairs; 147,278 unique strings across POS | A much smaller concept inventory; these are explicitly 3.0 statistics, not claimed 3.1 counts |
| OEWN 2025 | 10.8 MB gzipped WN-LMF XML / 9.5 MB zipped JSON; 2025+ XML 12.3 MB | Compact import; choose whether proper names belong in scope |
| GCIDE 0.54 (2024-12-31) | About 18 MB tar.gz / 14 MB tar.xz | Small download does not eliminate parser/content cleanup work |

Sources: [Kaikki raw downloads](https://kaikki.org/dictionary/rawdata.html), [English index/deprecation notice](https://kaikki.org/dictionary/English/index.html), [Princeton statistics](https://wordnet.princeton.edu/documentation/wnstats7wn), [OEWN downloads](https://en-word.net/downloads), and [GNU release index](https://ftp.gnu.org/gnu/gcide/?C=S%3BO%3DA). No dataset archive was downloaded to produce this comparison. Actual field coverage, import speed, and storage expansion remain unmeasured.

Kaikki reports roughly weekly-or-more-frequent updates. Lito should initially evaluate snapshots manually, not automatically replace production data whenever upstream refreshes. Princeton explicitly states that it is no longer developed. OEWN publishes versioned releases; 2025 separates proper nouns into Namenet, with a plus edition retaining curated names. GCIDE release dates are irregular. [Kaikki](https://kaikki.org/dictionary/rawdata.html), [Princeton status](https://wordnet.princeton.edu/), [OEWN release notes](https://en-word.net/downloads), [GNU releases](https://ftp.gnu.org/gnu/gcide/?C=S%3BO%3DA).

## Licensing consequences for Lito

**Wiktionary:** retain links to the reused entry pages, identify the source and CC BY-SA 4.0 license, and indicate transformations. Preserve additional attribution where supplied. Shared adaptations must satisfy share-alike, and database-right provisions may also matter. Do not promise that all application code must become CC-licensed, or that all derived data can remain proprietary: those are different questions and depend on what is adapted/shared. The proposed boundary is an attributed reusable dictionary-content layer kept distinct from application code and private user data. [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0/) and [Wikimedia section 7](https://foundation.wikimedia.org/wiki/Policy:Terms_of_Use#7._Licensing_of_Content).

**Princeton:** use and modification, including commercial use, are allowed under its own license. Carry its copyright, terms, and disclaimer with copies, including modified distributions; do not use Princeton's name as an endorsement. It is not public domain. [Princeton license](https://wordnet.princeton.edu/license-and-commercial-use).

**OEWN:** credit the OEWN team and Princeton, retain the underlying WordNet notices, link the CC BY 4.0 license, and identify modifications. Its own license does not add share-alike. [OEWN license](https://github.com/globalwordnet/english-wordnet/blob/main/LICENSE.md).

**GCIDE:** the current corpus is GPL-3.0-or-later even though much of its historical base is public domain. Distributing it or modified versions brings GPL notice/source requirements; do not label the whole modern corpus public domain. Its README warns about old definitions and markup limitations. The official license page was rate-limited during research, so the upstream README was read via the linked mirror; recheck the chosen release's license before any adoption. [GCIDE project](https://gcide.gnu.org.ua/), [upstream README mirror](https://github.com/GitMirroring/gcide), [GPL v3](https://www.gnu.org/licenses/gpl-3.0.html).

## Proposed first-source scope and update plan

1. Begin with English text and available IPA metadata. Keep audio URLs as provenance only; do not download/redistribute/play third-party audio until its file-level license/credit is recorded. Distinguish source-authored examples from external quotations and exclude unresolved rights cases from the first fixture/public output.
2. After schema agreement, select a tiny attributed fixture containing multiple senses/POS, an inflected form, a semantic relation, and missing optional fields. Do not commit an archive or generated bulk database.
3. Record source URL, upstream snapshot/extractor version, download checksum, import version, and attribution requirements. Preserve source records needed for debugging/reprocessing without treating their shape as our public API.
4. Design idempotency around versioned source identity and deterministic reconciliation. A repeated fixture import must not duplicate content. Do not assume sense array positions are permanent identifiers across snapshots.
5. Validate each candidate snapshot in staging with counts, rejected-record summaries, and sample word comparisons. A failed/incomplete run must not trigger deletion of missing words. Decide promotion/removal rules during domain design; preserve any later editorial overrides separately.
6. Keep live external APIs optional. Review their storage, attribution, audio, and redistribution terms separately before enrichment; do not blend their output into imported content without provenance.

These are implementation constraints for the accepted source. Detailed tables, keys, normalization/JSON boundaries, import runs/errors, and exact lookup rules are proposed in the [Stage B domain design](../dictionary-domain-design.md), approved by the owner on 2026-10-09.

## Approval and next step

The owner approved **Wiktionary via Kaikki's maintained raw export as the primary source, using attributed CC BY-SA 4.0 text with media/quotation rights handled separately** on 2026-10-09. This resolves the source decision; OEWN and GCIDE remain comparison alternatives, not selected sources.

Stage B is documented in [the dictionary domain design](../dictionary-domain-design.md). The owner subsequently approved that schema on 2026-10-09; Stage C is implemented with a tiny hand-adapted fixture. No large dataset download, application import, or application migration has been performed. See [operations](../dictionary-import.md).
