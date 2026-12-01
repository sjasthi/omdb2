# OMDB verification — December 1, 2026

The installed local XAMPP application passed all recorded checks after the online catalog assistant and demonstration imports. The verification made no application-code changes and performed no catalog writes on the live installation. CRUD, CSV import, online import and delete tests used exclusive disposable databases, which were removed afterward.

| Verification | Expected | Actual | Result |
|---|---|---|---|
| Seven regression suites | Every recorded assertion passes | 1,203/1,203 | PASS |
| Installed Apache application | Pages, assets, logins, role checks and source details respond correctly without technical errors | 161/161 | PASS |
| Live public sources | Movie/person/song lookup, previews, imports, credits, permissions and duplicate protection work | 19/19 in a disposable database | PASS |
| Browser workflows | Catalog filters, clear actions, create form labels/CSRF, both roles, member preview controls, mobile navigation and themes work | 22 recorded observations | PASS |
| Responsive layout | No page overflow at representative phone, tablet and desktop widths | 390, 768 and 1,366 pixels for catalog and assistant | PASS |
| Maintained PHP syntax | Files parse | 126/126 | PASS |
| Shared JavaScript syntax | Scripts parse | 3/3 | PASS |
| Installed source parity | Served code/config/schema matches reviewed checkout | 239/239 files, normalizing line endings | PASS |
| Database preservation | Complete row sets, counts and definitions remain unchanged during verification | All 24 tables matched before/after; 20 FKs present | PASS |
| Startup preflight | Database, schema, unique email and both roles available | ready=true | PASS |

Regression counts: 62 backend + 273 movie search + 40 online catalog + 314 security + 144 UI + 366 matrix + 4 session checks = **1,203**. Installed HTTP, live-provider and browser observations are separate totals. The 366 matrix cases are already included in the regression count.

## Current catalog and examples

The local catalog contains **3,998 movies, 28 people, 4 songs and 4 accounts** after the intentional demonstration additions. The original records remain present. This private catalog and its logins are not bundled with GitHub or the source ZIP; a new installation starts empty and can use fictional CSV samples or reviewed provider imports.

- **Interstellar (2014):** imported with available genre/country/language, 169-minute runtime, Christopher Nolan and ten listed cast members.
- **Steven Spielberg:** imported as a person with a Wikidata source link.
- **Imagine — John Lennon:** imported a selected live recording and its performer credit; the provider recording ID preserves which version was selected.
- **Matthew McConaughey + Christopher Nolan:** the combined local search returns Interstellar after its credits are imported.
- **Repeat import:** the same Interstellar source ID reuses the saved record instead of creating another movie.

One song-provider preview briefly returned a busy/unavailable error during the demonstration; retry succeeded. The subsequent 19-check live-provider acceptance run passed. External availability remains a dependency; local catalog browsing continues without it.

## Browser screenshots

![Verified desktop full-catalog home](screenshots/catalog-assistant-desktop.jpg)

![Verified member assistant at phone width](screenshots/catalog-assistant-phone.jpg)

The member preview permits source review and omits the import button. The browser viewport and dark theme were restored after verification, and the original administrator sign-in was restored.

## Evidence and reproduction

[Machine-readable expected/actual results](verification-20261201.json) include all installed HTTP and live-provider checks, browser observations, suite totals, syntax/source-parity counts and preservation outcomes. Private account data, database snapshots, passwords and server configuration are excluded.

The tested local application commit was `3d6201318595c3ac58f9a0cbb67d19f6a4a313b7`, whose complete Git tree was `aec72406e9558fbf9254c1f8dc3743e39fed9e44`. These identify the local application source before this documentation update. Connector publication may assign a different commit ID to the same reviewed tree; the upload verifies exact Git tree identity. Documentation and screenshots added afterward do not change runtime behavior.

Use [README test instructions](../README.md#tests-and-final-results) for the seven-suite runner and [online catalog behavior](online-catalog.md) for provider/import requirements. Deterministic regression tests inject provider responses and do not depend on external network availability; live-provider checks are recorded separately. PHP and JavaScript checks establish syntax, not PHPStan/Sonar results.

This verifies the installed Windows/XAMPP site and the recorded inputs. It does not repeat the [November 9 fresh-install proof](fresh-installation.md), or establish production load, exhaustive accessibility or a complete dependency security audit. See [known limitations](known-limitations.md).
