# WP Migration Toolkit

[![CI](https://github.com/yhotta345/wp-migration-toolkit/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/yhotta345/wp-migration-toolkit/actions/workflows/ci.yml)

English | [日本語](README.ja.md)

A WP-CLI toolkit for auditing WordPress content and supporting safe website migrations.

> WP Migration Toolkit is an independent project. It is not affiliated with, endorsed by or sponsored by the WordPress Foundation, WordPress.org or the WP-CLI project.

WP Migration Toolkit is a WP-CLI package that reads the raw `post_content` of your posts and reports what a theme change, plugin removal, domain move or redesign will have to deal with: shortcodes, Gutenberg blocks and URL references. Version 0.1.0 covers the **audit** step only; it does not change any content.

## Why

Before a migration you usually need answers to questions like:

- Which shortcodes from the old theme or a removed plugin are still in the content?
- Which saved blocks are no longer registered on the new site?
- How much content is classic editor HTML, and how much is block content?
- Where are links and images still pointing at the old domain?
- How many posts are affected, and which ones?

Checking thousands of posts by hand is not realistic, and `wp search-replace` or `wp post list` do not understand shortcode or block structure. This toolkit parses content with WordPress' own parsers and reports posts and occurrences separately, so you can size the work before you start.

## Features

- `wp migration audit`: one-pass overview (content formats, shortcodes, blocks, external URLs), with an optional per-post report.
- `wp migration shortcodes scan`: shortcode tags, registration status, filters for unregistered tags or a single tag.
- `wp migration blocks scan`: block names including nested blocks, registration status, filters by namespace or block.
- `wp migration urls scan`: hosts referenced from links, images, embeds and media, internal/external classification, filters by domain, type or external only.
- Output as table, CSV or JSON; per-post details with `--details`.
- Batched, keyset-paginated reads for large sites.
- Read-only: the toolkit itself never writes to the database or files and sends no HTTP requests.

## Requirements

| Component | Supported (target) | Verified in this repository |
|---|---|---|
| PHP | 8.1 or later | 8.1.32, 8.1.34, 8.3.37, 8.5.13 |
| WordPress | 6.6 or later | 6.6.2, 7.1.5 |
| WP-CLI | 2.11 or later | 2.11.0, 3.0.1 |
| Database | MySQL or MariaDB supported by your WordPress version | MySQL 8.4.13 |

Verified combinations (Docker, see [Development environment](#development-environment)): PHP 8.1.32 + WordPress 6.6.2 + WP-CLI 2.11.0, PHP 8.3.37 + WordPress 7.1.5 + WP-CLI 3.0.1, and PHP 8.5.13 + WordPress 7.1.5 + WP-CLI 3.0.1. The same three WordPress and WP-CLI combinations also pass on GitHub Actions (Ubuntu 24.04, PHP 8.1.34, 8.3.37 and 8.5.13, MySQL 8.4.13; see [Running tests](#running-tests)). Other combinations, MariaDB and multisite installations have not been tested.

## Installation

The toolkit is distributed as a WP-CLI package, not as a WordPress plugin. Nothing is installed into the WordPress site.

From GitHub (installs the `main` branch as `dev-main`; no credentials are needed):

```bash
wp package install https://github.com/yhotta345/wp-migration-toolkit.git
```

Installation from this URL has been verified in fresh Docker environments without GitHub credentials, with PHP 8.1.32 + WordPress 6.6.2 + WP-CLI 2.11.0 and PHP 8.3.37 + WordPress 7.1.5 + WP-CLI 3.0.1. Git is not required: Composer falls back to the GitHub archive.

From a local checkout:

```bash
wp package install /path/to/wp-migration-toolkit
```

Check the installation:

```bash
wp package list
wp help migration
```

Uninstall:

```bash
wp package uninstall yhotta345/wp-migration-toolkit
```

The package only requires PHP; it does not pull in WP-CLI or any other Composer dependency at install time.

## Quick start

Run these on a staging copy of your site first (see [Read-only behaviour](#read-only-behaviour)).

```bash
# Overview of published posts, pages and public custom post types
wp migration audit

# Shortcodes that are no longer registered
wp migration shortcodes scan --unregistered

# Blocks that are no longer registered on the server
wp migration blocks scan --unregistered

# Every reference to the old domain, per post
wp migration urls scan --domain=old.example.com --details

# Per-post report for a spreadsheet
wp migration audit --details --format=csv > audit.csv
```

## Commands

| Command | Purpose |
|---|---|
| `wp migration audit` | Summary of content formats, shortcodes, blocks and external URLs (post counts) |
| `wp migration shortcodes scan` | Shortcode tags with post and occurrence counts |
| `wp migration blocks scan` | Block names with post and occurrence counts |
| `wp migration urls scan` | Referenced hosts with post and occurrence counts |

Every command documents its options in `wp help`:

```bash
wp help migration
wp help migration audit
wp help migration shortcodes scan
wp help migration blocks scan
wp help migration urls scan
```

## Usage

### `wp migration audit`

```bash
wp migration audit
wp migration audit --post_type=post,page
wp migration audit --post_status=publish,draft
wp migration audit --post_id=123,456
wp migration audit --batch-size=100
wp migration audit --format=json
wp migration audit --details --format=csv > audit.csv
```

Summary metrics. All values are **numbers of posts**, never occurrence counts:

| Metric | Definition |
|---|---|
| `total_posts` | Posts scanned |
| `empty_content_posts` | `post_content` is empty or whitespace only |
| `classic_only_posts` | Not empty and contains no block delimiter (`<!-- wp:`) |
| `block_content_posts` | Contains at least one block delimiter. Content mixing classic HTML and blocks is counted here |
| `posts_with_shortcodes` | At least one shortcode, registered or not |
| `posts_with_unregistered_shortcode_candidates` | At least one unregistered shortcode candidate |
| `posts_with_unregistered_blocks` | At least one block that is not registered on the server |
| `posts_with_external_urls` | At least one URL whose host differs from the site host |

`empty_content_posts + classic_only_posts + block_content_posts = total_posts`.

With `--details`, one row per post is printed instead: `post_id`, `post_type`, `post_title`, `post_status`, `content_format` (`empty`, `classic` or `block`), `shortcode_occurrences`, `unregistered_shortcode_occurrences`, `block_occurrences`, `unregistered_block_occurrences`, `url_occurrences`, `external_url_occurrences`.

### `wp migration shortcodes scan`

```bash
wp migration shortcodes scan
wp migration shortcodes scan --unregistered
wp migration shortcodes scan --tag=old_button
wp migration shortcodes scan --tag=old_button --details
```

Summary fields: `tag`, `posts`, `occurrences`, `registered`. Detail fields: `post_id`, `post_type`, `post_title`, `post_status`, `tag`, `occurrences`, `registered`.

### `wp migration blocks scan`

```bash
wp migration blocks scan
wp migration blocks scan --unregistered
wp migration blocks scan --namespace=legacy-theme
wp migration blocks scan --block=legacy-theme/box
wp migration blocks scan --unregistered --details
```

Summary fields: `block`, `namespace`, `posts`, `occurrences`, `registered`. Detail fields: `post_id`, `post_type`, `post_title`, `post_status`, `block`, `occurrences`, `registered`.

### `wp migration urls scan`

```bash
wp migration urls scan
wp migration urls scan --external
wp migration urls scan --domain=old.example.com
wp migration urls scan --type=image
wp migration urls scan --domain=old.example.com --details
```

Summary fields: `host`, `posts`, `occurrences`, `internal`. Detail fields: `post_id`, `post_type`, `post_title`, `post_status`, `url`, `host`, `type`, `attribute`, `occurrences`, `internal`.

## Common options

| Option | Description | Default |
|---|---|---|
| `--post_type=<types>` | Comma-separated post types | Public post types except WordPress internal types |
| `--post_status=<statuses>` | Comma-separated post statuses | `publish` |
| `--post_id=<ids>` | Comma-separated post IDs | No restriction |
| `--format=<format>` | `table`, `csv` or `json` | `table` |
| `--batch-size=<number>` | Posts read per database query, 1 to 1000 | `200` |
| `--details` | Per-post rows instead of a summary | Off |

Selection rules:

- **Default post types** are the types registered with `public => true`, excluding WordPress internal types. On a default install this is `post` and `page`, plus any public custom post types.
- **WordPress internal types** are all built-in post types other than `post` and `page` (for example `attachment`, `revision`, `nav_menu_item`, `wp_block`, `wp_template`, `wp_template_part`, `wp_navigation`). They are rejected with an error even when requested explicitly.
- **Non-public custom post types** are not scanned by default but can be requested explicitly with `--post_type`.
- `trash`, `auto-draft` and `inherit` are never scanned and are rejected with an error.
- `--post_type`, `--post_status` and `--post_id` are combined with AND. For example, a draft is only included by `--post_id` if `--post_status` includes `draft`. Requested IDs that were not scanned are listed in a warning on STDERR.

Validation: unknown post types or statuses, non-positive or non-numeric IDs, unsupported formats, batch sizes outside 1–1000, empty list items such as `post,,page`, values given to flags (`--details=yes`) and unknown options all stop the command with a specific error message and exit code 1.

## Command-specific options

| Command | Option | Description |
|---|---|---|
| `shortcodes scan` | `--unregistered` | Only tags that are not registered |
| `shortcodes scan` | `--tag=<tag>` | Only this tag (exact, case-sensitive) |
| `blocks scan` | `--unregistered` | Only blocks that are not registered on the server |
| `blocks scan` | `--namespace=<namespace>` | Only blocks in this namespace, for example `legacy-theme` |
| `blocks scan` | `--block=<name>` | Only this block, for example `legacy-theme/box` |
| `urls scan` | `--domain=<host>` | Only this host: exact, case-insensitive match; subdomains are not included |
| `urls scan` | `--external` | Only hosts other than the site host |
| `urls scan` | `--type=<type>` | `link`, `image`, `embed` or `media` |

## Output examples

The examples below are real output from the fictional fixture data in [`tests/Fixtures/small-posts.php`](tests/Fixtures/small-posts.php) on the development environment (site host `localhost`).

```text
$ wp migration audit
+----------------------------------------------+-------+
| metric                                       | value |
+----------------------------------------------+-------+
| total_posts                                  | 9     |
| empty_content_posts                          | 2     |
| classic_only_posts                           | 3     |
| block_content_posts                          | 4     |
| posts_with_shortcodes                        | 3     |
| posts_with_unregistered_shortcode_candidates | 2     |
| posts_with_unregistered_blocks               | 1     |
| posts_with_external_urls                     | 3     |
+----------------------------------------------+-------+
```

```text
$ wp migration shortcodes scan
+-------------+-------+-------------+------------+
| tag         | posts | occurrences | registered |
+-------------+-------+-------------+------------+
| old_button  | 2     | 2           | false      |
| old_tab     | 1     | 2           | false      |
| old_gallery | 1     | 1           | false      |
| old_tabs    | 1     | 1           | false      |
| wmt_button  | 1     | 1           | true       |
| wmt_note    | 1     | 1           | true       |
+-------------+-------+-------------+------------+
```

```text
$ wp migration blocks scan --unregistered
+------------------+--------------+-------+-------------+------------+
| block            | namespace    | posts | occurrences | registered |
+------------------+--------------+-------+-------------+------------+
| legacy-theme/box | legacy-theme | 1     | 2           | false      |
+------------------+--------------+-------+-------------+------------+
```

```text
$ wp migration urls scan
+---------------------+-------+-------------+----------+
| host                | posts | occurrences | internal |
+---------------------+-------+-------------+----------+
| old.example.com     | 3     | 8           | false    |
| localhost           | 3     | 5           | true     |
| media.example.net   | 1     | 2           | false    |
| www.example.org     | 1     | 2           | false    |
| cdn.example.net     | 1     | 1           | false    |
| private.example.net | 1     | 1           | false    |
| res.example.net     | 1     | 1           | false    |
| sub.old.example.com | 1     | 1           | false    |
| video.example.com   | 1     | 1           | false    |
+---------------------+-------+-------------+----------+
```

Per-post output as CSV. The second title starts with `=`, so it is prefixed with `'` (see [CSV](#output-rules)):

```text
$ wp migration shortcodes scan --tag=old_button --details --format=csv
post_id,post_type,post_title,post_status,tag,occurrences,registered
4,post,"Fixture: shortcodes",publish,old_button,1,false
12,post,"'=HYPERLINK(""https://attacker.example.com"",""click"")",publish,old_button,1,false
```

```text
$ wp migration audit --details --format=csv --post_id=4,5,6
post_id,post_type,post_title,post_status,content_format,shortcode_occurrences,unregistered_shortcode_occurrences,block_occurrences,unregistered_block_occurrences,url_occurrences,external_url_occurrences
4,post,"Fixture: shortcodes",publish,classic,6,5,0,0,0,0
5,page,"Fixture: nested blocks",publish,block,0,0,12,2,2,1
6,post,"Fixture: URL references",publish,classic,0,0,0,0,18,15
```

JSON keeps integers and booleans as JSON types:

```text
$ wp migration blocks scan --unregistered --details --format=json
[{"post_id":5,"post_type":"page","post_title":"Fixture: nested blocks","post_status":"publish","block":"legacy-theme\/box","occurrences":2,"registered":false}]
```

When STDOUT is not a terminal (a pipe or a file), WP-CLI prints `table` output as tab-separated values without borders. Use `--format=csv` or `--format=json` for machine processing.

### Output rules

- Field names are English `snake_case`. Counts are integers.
- Summaries are sorted by occurrences (descending), then by the identifier (ascending). Detail rows are sorted by post ID, then by identifier. The same data always gives the same output.
- **JSON**: booleans are `true`/`false`, counts are numbers, values are not modified. No results print `[]`.
- **CSV**: booleans are `true`/`false`. Quotes, commas and line breaks are quoted by WP-CLI's CSV writer. The header row is printed even when there are no results. Text values that start with `=`, `+`, `-`, `@`, a tab or a carriage return are prefixed with `'` so spreadsheet software does not evaluate them as formulas (CSV injection). This applies to CSV only.
- **Table**: booleans are `true`/`false`. Control characters in values (for example ANSI escape sequences, tabs, line breaks, Unicode bidirectional overrides) are shown as visible escapes such as `\x1B` or `\u202E`, so post titles or URLs cannot change the terminal or the table layout. JSON escapes control characters itself; CSV keeps values unchanged.
- STDOUT contains only the report. Warnings (for example unmatched `--post_id` values) and errors go to STDERR, so piping works:

```bash
wp migration audit --format=json | jq .
wp migration shortcodes scan --format=csv > shortcodes.csv
wp migration blocks scan --unregistered --format=json > blocks.json
```

- Exit code `0`: the scan completed, including when unregistered blocks or shortcode candidates were found. Exit code `1`: invalid arguments, database errors or a parsing failure.
- The report is printed only after every selected post has been scanned. If the scan fails part-way (for example a database error in a later batch), nothing is printed to STDOUT, the error goes to STDERR and the exit code is `1`; a failed query is never treated as "no more posts".

## Use cases

- **Theme change**: list the theme's shortcodes and blocks (`--namespace=old-theme`) and the posts that use them before switching.
- **Plugin removal**: check whether a page builder's or form plugin's shortcodes are still used, and where (`--tag=... --details`).
- **Domain move or HTTPS switch**: find links and images still pointing at the old host (`urls scan --domain=old.example.com --details`).
- **Redesign planning**: estimate the share of classic vs. block content and the number of posts that need manual work.
- **Before and after a migration**: keep the JSON output of each step to compare counts (comparison itself is planned for a later version).

## Read-only behaviour

The toolkit itself performs no write operations:

- It reads posts with `SELECT` queries only and never inserts, updates or deletes posts, post meta, options or any other data.
- It does not change themes, plugins or files, and does not send data or HTTP requests anywhere (URLs are classified, never requested).
- Shortcodes are not executed, blocks are not rendered, and `the_content` filters are not applied: the analysis works on the raw `post_content` stored in the database.

WP-CLI still loads WordPress, the active theme and plugins to run the commands, as any WP-CLI command does. What other code does while WordPress boots (for example, a plugin writing an option on `init`) is outside the toolkit's control. For that reason:

- Run audits on a staging or local copy of the site first, and only run them in production after reviewing that environment.
- `--skip-plugins` / `--skip-themes` reduce what is loaded, but shortcodes and blocks registered by those plugins or themes will then be reported as unregistered.

The integration tests verify read-only behaviour by comparing checksums of all posts and post meta before and after running every command, and by logging every database query during the commands and asserting that none of the write queries originate from the toolkit's code.

**Reports may contain sensitive information.** Post titles, unpublished drafts and private posts (when you include those statuses), and internal host names can appear in the output. Store and share reports accordingly, and do not commit them to public repositories.

## Scope

Scanned:

- `post_content` of posts, pages and public custom post types (plus explicitly requested non-public custom post types).
- The post statuses you select (`publish` by default).
- In multisite installations, the single site selected with WP-CLI's `--url` (not tested yet).

Not scanned:

- Attachment records, revisions, trash, auto-drafts.
- Custom fields (post meta), options, widgets, navigation menus.
- Theme and plugin files, custom database tables.
- URLs in CSS, JavaScript, shortcode attributes, or only in block JSON attributes.
- HTML generated dynamically at render time (shortcode output, dynamic blocks).
- The content of synced patterns referenced by `core/block` (the reference itself is counted).
- Broken link checks of any kind.
- All sites of a multisite network in one run.

### What counts as what

**Shortcodes**: Tags are parsed with WordPress' shortcode grammar (`get_shortcode_regex()` with the candidate tag names, because the default only matches registered tags). Enclosing shortcodes count once (the closing tag is not counted separately); self-closing and attribute forms are supported; shortcodes nested inside a different enclosing shortcode are counted. Not counted: escaped shortcodes (`[[tag]]`), anything inside HTML comments and inside `pre`, `code`, `script`, `style` and `textarea` elements (which covers Gutenberg code and preformatted blocks). `registered` reflects the shortcodes registered in the WordPress environment the command runs in.

**Blocks**: Parsed with `parse_blocks()`; nested blocks (`innerBlocks`) are counted at any depth. Freeform/classic content (block name `null`) is not a block. `registered` means registered on the server through `WP_Block_Type_Registry` in the current environment.

**URLs**: Read with `WP_HTML_Tag_Processor` from these attributes:

| Element | Attribute | Type |
|---|---|---|
| `a` | `href` | link |
| `img` | `src`, `srcset` | image |
| `iframe` | `src` | embed |
| `video` | `src` | media |
| `video` | `poster` | image |
| `audio` | `src` | media |
| `source` | `src`, `srcset` | media |

- `http`, `https` and protocol-relative (`//host/...`) URLs use the URL's host; root-relative (`/path`) and path-relative (`img/a.jpg`) URLs are internal and attributed to the site host. Relative URLs are not resolved to absolute URLs.
- **Internal** means the host equals the host of `home_url()`, compared case-insensitively. Ports are ignored. Subdomains, including `www.`, are different hosts.
- HTML entities in attributes are decoded (`&amp;` → `&`).
- Ignored: `mailto:`, `tel:`, `javascript:`, `data:`, `blob:` and every other non-HTTP scheme, fragment-only references (`#top`), empty values, and `http(s)` URLs without a parsable host (for example `http://`).
- `srcset` candidates are split as in the HTML standard: a URL runs until whitespace, so commas inside URLs (common with image CDNs) are kept. Descriptors are not validated.
- **Privacy**: in `--details` output the `url` column has user info (`user:password@`), the query string and the fragment removed, because they may contain credentials, signed URL parameters or tokens. Hosts and counts are computed from the full URL before removal, so counts are not affected. URLs that differ only in their query string share one detail row with the combined count. The URL **path is shown unchanged**: paths can also contain sensitive data (for example private file names, signed tokens embedded in the path, or internal system names), so treat `--details` output as confidential. Errors and warnings never include URLs found in content.
- References starting with two slashes or backslashes in any combination (`\\host/`, `/\host/`) are treated as protocol-relative, as browsers do.

## Known limitations

- **Unregistered shortcodes are candidates.** Bracketed text such as `[Click here]` cannot be told apart from an unregistered shortcode with certainty. Two heuristics remove obvious cases for unregistered tags: Markdown links (`[text](url)`) and text where the tag name is not followed by whitespace, `/` or `]` (`[Note: ...]`). Tags starting with a digit (`[1]`) are not considered.
- Shortcode tag names are matched when they consist of ASCII letters, digits, `_` and `-` and start with a letter. Registered tags with other characters are not detected.
- Nesting a shortcode inside itself (`[box][box][/box][/box]`) is not supported by WordPress; the scanner reports what WordPress' own pairing would see.
- `pre`/`code` exclusion uses pattern matching on the raw content; unclosed elements are not excluded.
- Blocks registered only in JavaScript are reported as unregistered. Registration does not mean a block is valid or renders correctly in the editor; block validation is out of scope.
- Result rows are kept in memory until the scan has finished, in every format, so a failed scan never prints a partial report. With `--details` this grows with the number of findings (the rows contain only short fields, never post content).
- Malformed HTML is read the way `WP_HTML_Tag_Processor` reads it; when the markup becomes unparsable (for example an unclosed tag at the end), the rest of that post's HTML is skipped for URL detection.
- A host-less URL such as `www.example.com/page` (missing scheme) is a path-relative URL by definition and is reported as internal.
- Post titles are the raw stored values (no `the_title` filter).
- Multisite has not been tested.

## Large sites

- Posts are read in batches of `--batch-size` (default 200, maximum 1000) using keyset pagination on the primary key (`WHERE ID > last_id ORDER BY ID LIMIT n`). This keeps every query equally fast, and each post ID is read at most once per run.
- The scan is not a consistent snapshot. If posts are added, updated or deleted while an audit runs, the report can mix states: a post changed after its batch was read is reported as it was, a post deleted before its batch is read is missing, and a post added during the run may or may not be included. For exact results, audit a copy of the site or a period without editing.
- Only `ID`, `post_type`, `post_status`, `post_title` and `post_content` are selected. No `WP_Post` objects are created and no meta or term caches are primed.
- `audit` reads each post once and runs all scanners on it.
- Memory use for content grows with the batch size (one batch of `post_content` in memory), not with the number of posts. Result rows are additionally held until the scan has finished; with `--details` they grow with the number of findings.

Why `$wpdb` instead of `WP_Query`: `WP_Query` runs `pre_get_posts` and other query filters, so plugins such as multilingual or membership plugins can change which posts are returned; it has no keyset pagination; and it builds `WP_Post` objects and caches that the audit does not need. The repository uses only prepared `SELECT` statements on `$wpdb->posts`.

### Measurements

Measured on the development environment (Docker Desktop on an Apple M4 Mac, 10 CPUs and 8 GB RAM assigned to Docker; PHP 8.3.37, WordPress 7.1.5, WP-CLI 3.0.1, MySQL 8.4.13) with 6,011 posts (6,000 fictional posts generated by `scripts/seed.php perf` plus the small fixture set), statuses `publish,draft`. Wall time and peak memory are medians of 3 in-process runs by `scripts/benchmark.php`; peak memory is measured relative to the memory already used by WordPress and WP-CLI.

| Scenario | Output rows | Time (s) | Peak memory (MiB) |
|---|---|---|---|
| `audit --batch-size=50` | 8 | 0.16 | 0.2 |
| `audit --batch-size=200` | 8 | 0.13 | 0.6 |
| `audit --batch-size=1000` | 8 | 0.13 | 2.7 |
| `audit --details` | 6,011 | 0.14 | 14.2 |
| `shortcodes scan` | 6 | 0.02 | 0.6 |
| `blocks scan` | 12 | 0.04 | 0.6 |
| `urls scan` | 9 | 0.09 | 0.6 |
| `urls scan --details` | 10,522 | 0.11 | 23.5 |

With `--details`, every result row is held until the scan has finished, so peak memory grows with the number of rows (about 2–2.5 KiB per row in these runs).

As separate processes, `wp migration audit --post_status=publish,draft --format=json` took 0.24–0.46 s wall time with about 80 MB maximum resident memory, the same as `wp eval "1;"` (WordPress and WP-CLI boot). The generated posts are short (around 1 KB each); real sites with longer content and more plugins will be slower. Measure on a staging copy before running against large production databases.

## Development environment

Requirements: Docker with Docker Compose v2. PHP, Composer and WP-CLI run inside containers.

```bash
cp .env.example .env
./scripts/setup.sh
```

`setup.sh` can be run again safely. It:

1. Builds the WP-CLI image (official `wordpress:cli` image plus Composer and git) and starts MySQL and WordPress.
2. Installs WordPress at `http://localhost:8080` if it is not installed yet.
3. Installs the Composer dev dependencies (into a Docker volume).
4. Installs this repository as a WP-CLI package with `wp package install /workspace`.
5. Seeds the fictional fixture posts (`scripts/seed.php small`).

Run the commands:

```bash
docker compose run --rm wpcli wp migration audit
docker compose run --rm wpcli wp help migration
```

Use `-T` when piping or redirecting, so STDOUT and STDERR are not merged by the TTY:

```bash
docker compose run --rm -T wpcli wp migration audit --format=json | jq .
```

Services and data:

| Service | Image | Notes |
|---|---|---|
| `db` | `mysql:8.4.13` | Not published to the host |
| `wordpress` | `wordpress:7.1.5-php8.3-apache` | Published on `127.0.0.1:${WP_PORT}` (default 8080) only |
| `wpcli` | built from `docker/wpcli/Dockerfile` (`wordpress:cli-3.0.1-php8.3`) | Runs as uid/gid 33 (`www-data` of the WordPress image) |

- Data is kept in named volumes (`db_data`, `wordpress_data`, `vendor`, `wpcli_home`). `docker compose down` keeps them. `docker compose --profile cli down -v` deletes all of this project's volumes (without `--profile cli`, the volumes used only by `wpcli` are kept).
- The credentials in `.env.example` are for the local, disposable environment only.
- `tests/Fixtures/mu-plugins/wmt-dev-fixtures.php` is mounted as a must-use plugin. It registers the fictional post types, shortcodes and block used by the fixtures. It is not part of the package.
- Image versions and the port are set in `.env`. To run a second environment, for example with the minimum supported versions, use a separate env file with its own `COMPOSE_PROJECT_NAME` and `WP_PORT`:

```bash
sed -e 's/^COMPOSE_PROJECT_NAME=.*/COMPOSE_PROJECT_NAME=wp-migration-toolkit-min/' \
    -e 's/^WP_PORT=.*/WP_PORT=8081/' \
    -e 's/^WORDPRESS_IMAGE_TAG=.*/WORDPRESS_IMAGE_TAG=6.6.2-php8.1-apache/' \
    -e 's/^WPCLI_IMAGE_TAG=.*/WPCLI_IMAGE_TAG=cli-2.11.0-php8.1/' .env.example > .env.min
ENV_FILE=.env.min ./scripts/setup.sh
docker compose --env-file .env.min run --rm --workdir /workspace wpcli composer test
```

Test data (all fictional, reserved `example.com` / `example.org` / `example.net` domains only):

```bash
# Small fixture set used by the tests and the README examples
docker compose run --rm wpcli wp eval-file /workspace/scripts/seed.php small

# 6,000 posts for performance measurements, and the benchmark
docker compose run --rm wpcli wp eval-file /workspace/scripts/seed.php perf 6000
docker compose run --rm wpcli wp eval-file /workspace/scripts/benchmark.php

# Remove a fixture set again (only posts created by seed.php are deleted)
docker compose run --rm wpcli wp eval-file /workspace/scripts/seed.php reset perf
```

## Running tests

```bash
docker compose run --rm --workdir /workspace wpcli composer lint              # PHPCS: WordPress Coding Standards + PHPCompatibilityWP
docker compose run --rm --workdir /workspace wpcli composer test              # unit + integration
docker compose run --rm --workdir /workspace wpcli composer test:unit
docker compose run --rm --workdir /workspace wpcli composer test:integration
docker compose run --rm --workdir /workspace wpcli composer lint:fix          # PHPCBF
```

- **Unit tests** (`tests/Unit`) test the scanners and support classes. They load WordPress core (the scanners use WordPress' own parsers) but inject registration checks and do not need fixture data.
- **Integration tests** (`tests/Integration`) run the real `wp` binary with the package installed through `wp package install`, against the seeded fixtures: command registration and help, filters, exact post and occurrence counts, batching, all output formats, empty results, invalid arguments, CSV injection, and read-only verification.
- Outside Docker, set `WP_ROOT` to a WordPress installation with the fixture mu-plugin and seed data, and `WP_CLI_BIN` to the WP-CLI executable. [`.github/workflows/ci.yml`](.github/workflows/ci.yml) shows the steps.

The GitHub Actions workflow runs PHPCS on PHP 8.3 and both test suites on PHP 8.1 + WordPress 6.6.2 + WP-CLI 2.11.0, PHP 8.3 + WordPress 7.1.5 + WP-CLI 3.0.1, and PHP 8.5 + WordPress 7.1.5 + WP-CLI 3.0.1, on every push and pull request. All four jobs passed on 2026-12-03 (commit `0294d81`); the badge at the top shows the status of the latest run on `main`.

## Roadmap

Planned versions and features are tentative and are not a commitment to any release.

- **v0.1.0**: post content audit, shortcode scan, block scan, URL reference scan (this release)
- **v0.2.0**: custom fields, HTML classes, theme dependency audits
- **v0.3.0**: transformation rule definitions, dry run, diff output
- **v0.4.0**: content transformation, backup, rollback
- **v0.5.0**: before/after migration comparison and validation
- **v1.0.0**: stable release

See [docs/architecture.md](docs/architecture.md) for the design.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
