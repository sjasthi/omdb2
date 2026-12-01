# Online catalog assistant

Choose **Discover** after signing in. Movie/person lookup uses [Wikidata's APIs](https://www.wikidata.org/wiki/Wikidata:Data_access); song lookup uses [MusicBrainz's recording search](https://musicbrainz.org/doc/MusicBrainz_API/Search). No API key is needed for these public metadata lookups. This feature retrieves source records; it does not run a generative AI model, invent missing facts, or guarantee that every title is available.

## Workflow

1. Select Movies, People, or Songs and enter a title/name. An optional artist narrows songs to a performer.
2. Review the year, description, artist and source link. Different recordings of the same song can have different IDs and release dates.
3. Choose **Preview** to reload canonical provider details. Review the local display name, release year and listed credits.
4. An administrator can choose **Import into OMDB**. Members can search/preview but cannot import. A preview belongs to its login session and expires after 15 minutes.
5. The app opens the imported/reused local record. Its **Catalog sources** section links to the original provider. The assistant also lists the latest sourced records.

Movie imports can include up to three directors and ten listed cast members. Cast is stored as generic **Cast**, since a Wikidata cast claim does not establish leading/supporting billing. Available genre, country, language and running time populate a new movie's metadata. Unsupported/missing fields remain empty. Song imports can create performer credits; they do not infer film soundtracks. Attach a song to a movie using the existing Songs action when that relationship is verified.

## Existing data and identity

`catalog_sources` identifies a record by `(provider, kind, external_id)`. Repeated imports of the same source reuse its local ID. One unambiguous exact movie-title/year or person-name match can be reused, and a local ID already assigned to another ID from that same provider is not merged. Ambiguous matches create a separate record. This matching is conservative but does not replace a human's review of homonyms/remakes.

Existing titles, dates and optional metadata are not overwritten. Adding credits is optional and uses the existing relationship keys. Related inserts and source mappings share a transaction. An advisory database lock serializes online imports, and primary/foreign keys guard identity and ownership. Deleting a local record cascades to its source rows; re-import can then create a new local record without dangling provenance.

The original field limits remain: movie titles 180, stage names 30 and song titles 20 characters. The preview exposes the complete provider name and an editable bounded local name; review any shortening before importing. The full provider title remains in `catalog_sources.source_title`. Credits whose names exceed the stage-name limit are explicitly skipped. Genres/country/language use the existing bounded metadata fields. Lyrics, audio and posters are not downloaded.

## Installation and migration

Fresh `sql/schema.sql` creates **24 tables and 20 cascading foreign keys**, with no accounts/data. Existing installations back up first, then run `tools/migrate.php --check` and `--apply` with a migration account. The additive [008 migration](../sql/migrations/008_online_catalog.sql) creates `catalog_sources` and records its version. It does not replace existing application records. Return to the restricted application account afterward. Web requests never execute schema DDL.

The source table has nullable movie/person/song FKs and a CHECK constraint requiring exactly the owner corresponding to `kind`. Its original-title/source-URL fields record provenance; API-generated links are rebuilt from allowlisted provider IDs when displayed. The existing schema/migration contract regression covers fresh and legacy upgrade equivalence.

## Network behavior and privacy

PHP cURL must have a trusted CA bundle. HTTPS peer/host verification stays enabled. Requests go only to fixed Wikidata/MusicBrainz endpoints; redirects, arbitrary URLs and client-selected hosts are unsupported. Response size and timeouts are bounded. Server errors use plain messages, with diagnostics kept in private logs.

Only the entered search, optional artist and selected public record IDs go to providers. Application emails, passwords and local database contents are not sent. Read results are cached for 15 minutes in the operating system's temporary directory outside the web root, with a bounded cache and expiry. A shared provider lock paces requests across sessions/installations. The identifying user agent uses this project's repository URL. See [MusicBrainz rate limits](https://musicbrainz.org/doc/MusicBrainz_API/Rate_Limiting).

[Wikidata structured data](https://www.wikidata.org/wiki/Wikidata:Licensing) and [MusicBrainz core data](https://musicbrainz.org/doc/About/Data_License) use CC0. MusicBrainz's public API has [non-commercial-use conditions](https://musicbrainz.org/doc/MusicBrainz_API); commercial hosting needs the appropriate provider agreement. Network coverage and availability are external dependencies. Normal local catalog browsing works without provider access.

## Verification

`tests/online-catalog.php` tests the provider normalization boundary with deterministic transport responses and the importer against disposable databases: type/ID validation, source identity, credits, idempotence, preservation, rollback, deletion and re-import. The standard runner includes this suite. The HTTP tests cover login, USER/admin write restrictions, CSRF, forged preview tokens, query escaping and protected helper paths. Provider outages are ordinary errors; a failing external source does not roll back unrelated catalog work.

Tests do not import into a live catalog. Live-provider smoke checks are separate from deterministic CI tests and verify current response shapes rather than permanent provider availability.

[December 1 recorded verification results](online-catalog-results.json).
