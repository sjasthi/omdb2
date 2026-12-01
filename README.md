# OMDB2 — Online Movie Database

OMDB2 is a PHP/MySQL catalog for movies, people, songs, and their credits. Visitors can browse and search; signed-in members also use reports and games. Administrators maintain the catalog, relationships, posters, imports, and member accounts.

This repository contains the application, an empty schema, fictional sample data, installation instructions, screenshots, and reproducible tests. Start here for a new installation; an old developer database or password is not required.

**Current verification: December 1, 2026.** All **1,203 regression checks**, **161 installed-site HTTP checks**, **19 live-provider checks**, and **22 browser observations** passed. Both login roles, admin-only writes, CSV/online imports, searches, dark mode and desktop/tablet/phone layouts were checked. All 24 live database tables remained unchanged during verification. [Results and screenshots](docs/verification-20261201.md).

**Prior baseline verification: November 24, 2026.** The application before the online assistant passed **1,141 regression checks** and **130 additional installed-site HTTP checks**. Both existing login roles, search, dark mode and representative phone/tablet/desktop layouts were checked. The complete 23-table local catalog remained unchanged. See the [presentation-readiness report](docs/presentation-readiness-20261124.md) for scope and expected/actual evidence.

![OMDB home page with the fictional sample catalog](docs/screenshots/home.jpg)

## Presentation and rehearsal

The [presentation kit](docs/presentation/README.md) includes a ten-minute speaking outline, a three-minute demo sequence, professor Q&A, startup checks, and an offline screenshot walkthrough. On Windows, `tools/start-demo.ps1` can start the configured local servers and verify the schema, account roles and prepared sample search without changing data. See the [startup instructions](docs/presentation/startup.md) before using a custom database port.

The home page lists recently added movies. Movies, People and Songs each have a **Clear filters** button that resets the table's global and column searches. [Help](help.php) explains these controls. Private login notes and machine-specific launchers stay outside the repository.

Choose **Dark mode** beside the account badge to switch themes. OMDB follows the device color preference until you choose a theme, then remembers that choice in this browser. The preference applies across pages and sign-in sessions, including safe error pages. It does not change your account or database records. See [dark-mode usage and verification](docs/dark-mode.md).

The original local catalog was restored with the current code on November 17, 2026: **3,997 movies, 15 people, 3 songs and 4 accounts**. See the [catalog-restoration verification](docs/full-catalog-restoration.md). Existing database data and local credentials remain private, outside the source package. Separate installations now use separate login cookies.

The December 1 assistant demonstration added **Interstellar**, its director/cast, **Steven Spielberg**, and a live **Imagine** recording with John Lennon. The local catalog now has **3,998 movies, 28 people, 4 songs and 4 accounts**. Repeating the Interstellar import reused the same record. These are local demonstration records, not bundled seed data.

The restored full catalog and the optional three-movie fictional sample catalog are separate installations. A fresh GitHub install does not include the private 3,997-movie database or its accounts. Create your own logins using the steps below. Do not import the empty schema over an existing catalog; follow [the backup and upgrade guide](docs/deployment.md#updating-an-existing-installation).

## Online catalog assistant

Sign in and choose **Discover** to search Wikidata for movies/people or MusicBrainz for songs. No API credentials are needed. Results show the source, date and artist/description; **Preview** reloads a canonical source record. Members can search/preview, while **Import into OMDB** is available only to administrators and requires POST plus a CSRF token.

The assistant imports reviewed titles, movie years and available movie metadata, with optional directors/cast or recording performers. It records external IDs and source links, prevents repeated imports of the same source ID, and keeps existing local fields intact. Song lyrics, audio and poster images are not downloaded. This is provider-backed lookup rather than generative AI; no provider can guarantee every requested title or credit. [Usage, privacy, limitations and implementation](docs/online-catalog.md).

Try these examples after installing the source-tracking update:

1. **Discover → Movies**: search **Interstellar**, preview its 2014 record, and import it with credits as an administrator. New records receive available genre, country, language and runtime; existing local fields are preserved.
2. **Discover → People**: search **Steven Spielberg**, verify the source, then import his name.
3. **Discover → Songs**: search **Imagine** with artist **John Lennon**. Review the recording/version and performer before importing; release dates can differ between recordings.
4. **Search**: combine cast member **Matthew McConaughey** with director **Christopher Nolan**. After importing Interstellar with credits, it should match. Repeat the same source import to confirm the existing local ID is reused.

Members can follow the search/preview steps; only administrators see import controls. An internet connection is needed for source lookups. If a provider is busy, retry later; local browsing and previously imported records remain available.

Existing installations must back up their database and apply the additive `008_online_catalog` migration using a database migration account:

```powershell
& C:\xampp\php\php.exe tools/migrate.php --check
& C:\xampp\php\php.exe tools/migrate.php --apply
& C:\xampp\php\php.exe tools/check-demo.php
```

The web application's restricted account should remain in use for ordinary browsing/importing. The migration adds one source-tracking table and three cascading foreign keys; it does not replace existing catalog data. Fresh installations use the updated schema directly.

## Requirements

| Component | Requirement |
|---|---|
| Web server | Apache with PHP and `.htaccess` enabled (`AllowOverride All`) |
| PHP | 8.0+; `mysqli` with mysqlnd, `mbstring`, `fileinfo`, `session`, and `json`; `curl` with a trusted CA bundle for online lookup |
| Database | MariaDB 10.4+ or MySQL 8.0; InnoDB and UTF-8 support |
| Browser | JavaScript and cookies enabled |
| Source download | Git, or GitHub's **Code → Download ZIP** |
| Tests / ZIP builder only | Python 3.12+, Git, PHP CLI, MySQL command-line client |

XAMPP supplies Apache, PHP and MariaDB on Windows. Fresh installation was verified with PHP 8.0.30 / MariaDB 10.4.32; GitHub Actions also exercises MySQL 8.0. Application assets are included locally. Composer, Node/npm, a movie API key, and a cloud account are not needed. See [known limitations](docs/known-limitations.md) for deployment scope and legacy dependencies.

## Install with XAMPP on Windows

These examples use a **new** folder `C:\xampp\htdocs\omdb-final`, a **new** database `omdb_final`, Apache port 80 and database port 3306. Use your chosen names/ports consistently. Keep an existing installation in its own folder/database.

### 1. Start XAMPP and check PHP

Start **Apache** and **MySQL** in XAMPP Control Panel. The MySQL button starts MariaDB in XAMPP. Confirm `http://localhost/` and `http://localhost/phpmyadmin/` open.

```powershell
& C:\xampp\php\php.exe -v
& C:\xampp\php\php.exe -m
```

Confirm the required extensions. Enable missing extensions in `C:\xampp\php\php.ini`, then restart Apache. Preserve the repository's `.htaccess` files; they protect configuration, includes, tooling, and database files.

### 2. Download a fresh copy from GitHub

```powershell
git clone https://github.com/sjasthi/omdb2.git C:\xampp\htdocs\omdb-final
Set-Location C:\xampp\htdocs\omdb-final
git rev-parse HEAD
```

Record the commit for your installation notes. For a ZIP download, extract so `README.md`, `index.php`, `sql`, and `vendor` are directly inside `omdb-final`, rather than an extra `omdb2-main` folder. The app runs from a ZIP; Git is needed for the package builder and tracked-source checks.

### 3. Create and import the database

In phpMyAdmin, choose **New**, create `omdb_final` with collation **utf8mb4_unicode_ci**, select that database, then use **Import** to load `C:\xampp\htdocs\omdb-final\sql\schema.sql`.

Expected: **24 tables**, **20 cascading foreign keys**, and **zero accounts**. This includes online source tracking. The schema contains no production records or passwords. Historical dumps are not installation inputs.

Alternatively, use PowerShell. `-p` prompts privately for your local database administrator password; on stock local XAMPP with no root password, press Enter.

```powershell
& C:\xampp\mysql\bin\mysql.exe -h 127.0.0.1 -u root -p -e "CREATE DATABASE omdb_final CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
& C:\xampp\mysql\bin\mysql.exe -h 127.0.0.1 -u root -p omdb_final -e "SOURCE C:/xampp/htdocs/omdb-final/sql/schema.sql"
```

Use **one** import method on an empty database. An existing-table error usually means it was already imported. [Schema diagram and data dictionary](docs/schema.md) explain the tables.

### 4. Configure the database connection

For a restricted application account, use phpMyAdmin **User accounts** to create a database user with a private password and **SELECT, INSERT, UPDATE, DELETE on `omdb_final` only**. Import/migration uses a separate account with DDL privileges. A stock local XAMPP root account can be used for a classroom-only installation; the fresh verification tested a restricted application account.

```powershell
Copy-Item db_credentials.example.php db_credentials.php
notepad db_credentials.php
```

Fill in the existing constants:

| Setting | Local value |
|---|---|
| `DB_SERVER` | `127.0.0.1`; use `127.0.0.1:3307` for database port 3307 |
| `DB_USER` | The database account you selected |
| `DB_PASS` | Its private password; blank only if that local account has no password |
| `DB_NAME` | `omdb_final` |

Save locally. This file is ignored by Git and must never be uploaded. This is the **database** login, not an application email/password. Verify with `git check-ignore db_credentials.php`.

Alternatively provide all four server-environment variables: `OMDB_DB_SERVER`, `OMDB_DB_USER`, `OMDB_DB_PASS`, `OMDB_DB_NAME`. Environment variables in a PowerShell window do not configure an already-running Apache process; the local file is simplest for XAMPP.

### 5. Create your first administrator

Run the CLI bootstrap once while `users` is empty. Choose your own email and a private password of **12–72 UTF-8 bytes**. This example prompts without putting the password in command history:

```powershell
$adminEmail = Read-Host 'Administrator email'
$adminSecret = Read-Host 'Administrator password (12-72 bytes)' -AsSecureString
$env:OMDB_ADMIN_PASSWORD = [System.Net.NetworkCredential]::new('', $adminSecret).Password
try {
    & C:\xampp\php\php.exe tools/create-admin.php $adminEmail
} finally {
    Remove-Item Env:OMDB_ADMIN_PASSWORD -ErrorAction SilentlyContinue
    $adminSecret.Dispose()
}
```

Expected: **Initial administrator created.** Bootstrap refuses another administrator once any account exists. There are **no default application logins**; a previous developer's accounts are not created by the schema.

Optional read-only schema check:

```powershell
& C:\xampp\php\php.exe tools/migrate.php --check
```

Expected: exit 0 and no blockers or pending updates. Fresh setup already includes migrations `007_database_cleanup` and `008_online_catalog`; do not import the schema again.

### 6. Open the application and sign in

Open **http://localhost/omdb-final/**, choose **Sign in**, and enter the application email/password you created. You should see **Administrator** and **Admin**.

Use **Admin → Create user account** to create a member. Account creation always creates `USER`; submitted role overrides cannot create administrators. Sign out and sign in as the member to confirm that Admin and catalog write controls are absent.

| Role | Functions |
|---|---|
| Guest | Browse/view/search the public catalog |
| `USER` / Member | Public features, signed-in reports and games, plus Discover search/preview; catalog is read-only |
| `ADMIN` | Create/edit/delete records, manage relationships, CSV and reviewed online imports, posters, puzzle data, and USER accounts |
| `SUPER-ADMIN` | Same management policy as ADMIN; no separate promotion screen |

Administrative endpoints enforce login, role, method and CSRF protection when opened directly, too.

### 7. Import optional samples and try the main workflow

An empty catalog is expected. To reproduce the screenshots, import [movies.csv](examples/movies.csv), [people.csv](examples/people.csv), and [songs.csv](examples/songs.csv) through **Admin → Import data**, selecting the matching record type. Expected: 3 movies, 3 people, 1 song. These records are fictional.

Follow [the sample guide](examples/README.md) to attach credits through a movie's **People** and **Songs** actions. Search for **Avery Stone** under Cast member and **Morgan River** under Director: Harbor Lights should be the single match. Catalog searches use stored records. Use **Discover** separately to review online metadata and let an administrator import it.

CSV is UTF-8, **no header or ID column**, with these exact column orders:

| Record type | Columns, from left to right |
|---|---|
| Movies | Native title, English title, release year |
| People | Stage name, first name, middle name, last name, gender |
| Songs | Song title, lyrics, theme |

Use an empty field for an optional value; keep its comma so the column count stays correct. Accounts and relationships are not imported by these files. The limit is 10,000 records and a 5 MB application cap. Quoted commas/newlines work. Invalid rows roll back the upload. Movie native-title/year duplicates are skipped; people/songs create new rows on repeat imports. PHP may impose a lower upload limit. To allow 5 MB, configure `upload_max_filesize=5M` and `post_max_size=8M` in PHP, then restart Apache.

### 8. Check startup before a demonstration

From the installed application's folder, this read-only CLI check verifies the connection, catalog tables, 20 cascading foreign keys, unique email index and both account roles:

```powershell
& C:\xampp\php\php.exe tools/check-demo.php
```

Expected: `"ready": true`. Create a member in step 6 before checking both roles. Add `--require-demo` only after importing the fictional samples **and attaching their credits**. An ordinary/full catalog should use the command above without that flag.

In an existing PowerShell 7 terminal whose script policy permits local scripts, the optional launcher starts missing configured local servers and checks the sign-in form:

```powershell
& .\tools\start-demo.ps1 -OpenBrowser
```

For a non-default database instance, also supply `-DatabaseConfig C:/your-local-database/my.ini`. The app's private configuration must use that instance's port. The launcher does not import, migrate, reset or create records. It does not change execution policy. If scripts are blocked, start the configured servers manually and run the PHP check. See [startup and rehearsal details](docs/presentation/startup.md). Machine-specific shortcuts and credentials stay outside Git; a shortcut that hard-codes an uninstalled runtime may need to be recreated after an update.

## Screenshots and help

[Screenshot walkthrough](docs/screenshots.md): home, sign-in, member/admin controls, combined search, imports, forms, Help, and a phone layout. The [December 1 verification](docs/verification-20261201.md#browser-screenshots) adds the current full-catalog desktop and member phone assistant screens. **Help** inside the app explains current user workflows.

## Troubleshooting

| Symptom | Check |
|---|---|
| Cannot connect | Apache is running; use its port, e.g. `http://localhost:8080/omdb-final/` |
| Whole app is 404 | `index.php` is directly under `htdocs/omdb-final`; URL matches folder |
| Generic database error | Private Apache/PHP log, all connection settings, database port, schema and grants |
| Unknown table / empty catalog | Import schema into `DB_NAME`; an empty catalog is normal before adding data |
| Bootstrap fails | Empty `users`, valid email/password, CLI uses the same local configuration |
| USER cannot open Admin | Expected role enforcement; use the administrator account |
| Search has no matches | Add people and credits first; shorten a name or clear filters; use Discover for reviewed online lookup |
| Discover cannot load source data | Check internet access, PHP cURL and its trusted CA bundle; a busy provider may need a later retry |
| Discover has no import button | Sign in as an administrator and apply migration 008 with the migration account |
| CSV rejected | File type, encoding, column order, field lengths and PHP upload limits |
| Styling/tables missing | Preserve local assets, enable JavaScript, inspect browser console |
| XAMPP permission-table corruption | Database-server installation issue; use a clean instance or verified server backup. App schema import cannot repair MariaDB system tables |

For database port 3307, add `-P 3307` to MySQL CLI commands and use `127.0.0.1:3307` for `DB_SERVER`. The independent clean verification instance on this PC used 3307. Keep technical log details out of public screenshots/reports.

## Database, changes and limitations

- [Schema diagram and table/column dictionary](docs/schema.md)
- [Backend ownership, transactions and migration](docs/database.md)
- [Changes from the original sjasthi/omdb2](docs/changes-from-original.md)
- [Known limitations and remaining work](docs/known-limitations.md)
- [Deployment, backups and upgrades](docs/deployment.md)
- [Security model and historical credential follow-up](SECURITY.md)

## Tests and final results

With the database server running, from a Git clone:

```powershell
python tests/run_week9.py --php C:/xampp/php/php.exe --mysql C:/xampp/mysql/bin/mysql.exe --output C:/omdb-test-results/final
```

The **test** database account needs CREATE/DROP DATABASE privileges. Set `OMDB_TEST_DB_SERVER`, `OMDB_TEST_DB_USER`, and `OMDB_TEST_DB_PASSWORD` if needed. This runner creates random accounts and exclusive disposable databases, copies source without local credentials, runs seven suites, records expected/actual/pass/fail, and cleans up. Never point standalone HTTP scripts at a live database. For a custom database port, both PHP's `mysqli.default_port` and the MySQL client's port must match; the [final report](docs/final-test-report.md#reproduction-and-limits) documents the isolated port-3307 setup.

The **December 1** run passed **1,203 regression checks**: 62 backend, 273 combined search, 40 online-catalog, 314 security HTTP, 144 UI HTTP, 366 edge-case matrix and 4 installation-session checks. Separately, the installed Apache site passed **161 HTTP checks**, live providers passed **19 disposable-database checks**, and the browser passed **22 observations** at desktop, 768-pixel tablet and 390-pixel phone widths. Syntax checks passed for **126 maintained PHP files** and **three shared JavaScript files**. All **239 compared source/config/schema files** matched the local checkout. [Current report](docs/verification-20261201.md) includes expected/actual outcomes, screenshots and data-preservation evidence.

The November 24 baseline run passed **1,141 functional checks**: 62 backend, 273 combined search, 307 security HTTP, 134 UI HTTP, 361 matrix cases and 4 installation-session checks. The 361 matrix cases are included in that total. November 24 additionally verified 130 HTTP checks on the installed full catalog, 123 PHP files and three maintained JavaScript files for syntax, a tracked-source secret scan and representative responsive/theme/login flows. Those installed-site and browser observations are reported separately from the regression total.

The earlier independent fresh GitHub installation passed **1,135 functional checks** and **38 fresh-install acceptance checks** on November 9; the later total includes the added poster/session cases. See the [November 24 presentation-readiness evidence](docs/presentation-readiness-20261124.md), [final static-analysis and functional-test report](docs/final-test-report.md) and [fresh-install record](docs/fresh-installation.md). GitHub Actions repeats syntax, secrets and all seven suites on MariaDB 10.4 and MySQL 8.0.

Enable local hooks with `git config core.hooksPath .githooks` and PHP on PATH. Before uploading, run `php tools/check-secrets.php --all`. These checks do not erase old Git history.

## Build a deployment ZIP

From a clean Git clone at the commit you want to deliver:

```powershell
python tools/package-release.py --output C:/omdb-delivery/omdb2-final.zip
```

The ZIP contains tracked source, schema/migration, examples, screenshots, docs and local assets under `omdb-final/`. Its adjacent JSON manifest records the commit, source-tree ID and ZIP SHA-256. Local configuration, Git history, test logs and live database rows are excluded. Extract into XAMPP and follow the same steps above. See [deployment details](docs/deployment.md).
