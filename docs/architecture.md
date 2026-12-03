# Architecture

This document describes the design of WP Migration Toolkit v0.1.0. Sections marked **Future** describe plans that are not implemented.

## Overview

The toolkit is a WP-CLI package. Composer autoloads `bootstrap.php` whenever WP-CLI starts; the bootstrap registers the `wp migration` command tree. Commands run after WordPress has loaded, so the scanners can use WordPress' own parsers and registries.

```mermaid
flowchart LR
    CLI["wp migration ..."] --> Cmd["Command layer<br/>src/Commands"]
    Cmd --> Opt["ScanOptions<br/>(validation)"]
    Cmd --> Runner["ScanRunner"]
    Runner --> Repo["PostRepository<br/>(batched SELECT)"]
    Repo --> DB[("wp_posts")]
    Runner --> Finder["per-post finder<br/>(closure in the command)"]
    Finder --> SS["ShortcodeScanner"]
    Finder --> BS["BlockScanner"]
    Finder --> US["UrlScanner"]
    Runner --> Tally["Tally<br/>(posts vs occurrences)"]
    Tally --> Fmt["ResultFormatter<br/>(WP-CLI formatter)"]
    Runner --> Fmt
    Fmt --> OUT["STDOUT"]
    Cmd -. errors / warnings .-> ERR["STDERR"]
```

## Data flow

1. WP-CLI parses the arguments against the command's PHPDoc synopsis. Unknown options are rejected by WP-CLI itself.
2. `ScanOptions::from_assoc_args()` validates and normalises the common options (post types and statuses against the current registry, IDs, format, batch size, flags). Commands validate their own options (`--tag`, `--block`, `--domain`, ...). Validation errors are `InvalidArgumentException`s.
3. `PostRepository::each_post()` yields `PostRecord`s in ascending ID order, one batch at a time.
4. For each post, the command's *finder* closure calls the scanners and returns that post's findings, keyed by a grouping key, each with its output fields and an `occurrences` count for that post.
5. Without `--details`, `ScanRunner::summarize()` feeds findings into a `Tally`, which counts posts and occurrences separately and sorts the rows. With `--details`, `ScanRunner::detail_rows()` yields one row per post and finding (a generator).
6. `ResultFormatter` encodes values per format (booleans, CSV formula neutralisation) and hands the rows to `WP_CLI\Utils\format_items()`.
7. `CommandRunner` converts exceptions into `WP_CLI::error()` (STDERR, exit code 1) and prints a warning for `--post_id` values that were not scanned.

`audit` uses the same scanners in a single pass: each post is read once and given to all three scanners; summary counters are incremented per post, never recomputed.

## Layers

| Layer | Classes | Responsibility |
|---|---|---|
| Command | `Commands\AuditCommand`, `ShortcodeCommand`, `BlockCommand`, `UrlCommand`, `MigrationNamespace`, `CommandRunner` | CLI arguments and help (PHPDoc), command-specific validation, choosing summary or details, error handling |
| Scanner | `Scanner\ShortcodeScanner`, `BlockScanner`, `UrlScanner`, `UrlReference`, `ContentClassifier` | Parsing one post's content. No database access, no output, no knowledge of options |
| Repository | `Repository\PostRepository`, `PostRecord` | Batched, read-only post retrieval |
| Support | `Support\ScanOptions`, `ScanRunner`, `Tally`, `ResultFormatter` | Common options, scan loop, aggregation, output encoding |
| Entry | `bootstrap.php`, `MigrationToolkit` | Runtime checks and command registration |

Scanners receive plain strings and return plain arrays or value objects, so they can be tested without a database. Registration checks are injected through the constructor (defaulting to `shortcode_exists()` and `WP_Block_Type_Registry`), so tests do not depend on what a site has registered.

## WordPress APIs used

| API | Used for |
|---|---|
| `$wpdb->prepare()`, `$wpdb->get_results()`, `$wpdb->posts` | Batched `SELECT` of posts |
| `get_post_types()`, `get_post_type_object()`, `post_type_exists()`, `get_post_stati()` | Validating and defaulting post types and statuses |
| `get_shortcode_regex()`, `shortcode_exists()` | Shortcode grammar and registration |
| `has_blocks()`, `parse_blocks()`, `WP_Block_Type_Registry` | Block detection, parsing and registration |
| `WP_HTML_Tag_Processor` | Reading HTML attributes |
| `wp_parse_url()`, `home_url()` | URL parsing and the site host |
| `get_bloginfo( 'version' )` | Minimum WordPress version check |
| `WP_CLI::add_command()`, `WP_CLI\Utils\format_items()`, `WP_CLI::error()`, `WP_CLI::warning()` | Command registration, output, errors |

## Shortcode analysis

`get_shortcode_regex()` builds WordPress' shortcode pattern for a list of tag names, and by default uses the registered tags. Relying on the default would make unregistered shortcodes, the main target of a migration audit, invisible. The scanner therefore:

1. Blanks out regions where shortcodes are not executed or are shown literally: HTML comments (this also hides block delimiter JSON), and `pre`, `code`, `script`, `style`, `textarea` elements. Replacing with a space instead of removing keeps the surrounding text from merging into a new match.
2. Collects candidate tag names with a loose pattern (`[` + a name starting with a letter).
3. Matches the text with `get_shortcode_regex( $candidates )`, i.e. WordPress' own grammar. Attributes, self-closing and enclosing forms and escaping (`[[tag]]`) behave as in `do_shortcode()`. An enclosing shortcode is one match, so the closing tag cannot be double counted.
4. Recurses into the content of enclosing shortcodes to find nested shortcodes of other tags (depth-limited).
5. For unregistered tags only, drops matches that are almost certainly prose: Markdown links (`[text](...)`) and names followed by something other than whitespace, `/` or `]`.

Shortcodes are never executed. Results for unregistered tags are called *candidates* everywhere in the output and documentation.

## Block analysis

`parse_blocks()` is WordPress' block parser; using it guarantees that delimiters are read exactly as the editor and renderer read them, including the `core/` namespace for short names. The scanner walks `innerBlocks` recursively and ignores freeform chunks (`blockName === null`). `core/block` (synced pattern references) is counted as a block; the referenced pattern is not loaded. Registration is checked with `WP_Block_Type_Registry::is_registered()` and cached per name for the run. Validity, rendering and JavaScript-only registrations are out of scope.

`has_blocks()` (a check for `<!-- wp:`) is used before parsing to skip classic posts cheaply, and by `ContentClassifier` to classify content as `empty`, `classic` or `block`.

## URL analysis

`WP_HTML_Tag_Processor` reads attributes following the HTML parsing rules: quoting, case-insensitive names, character references (attribute values come back decoded) and comments (skipped). Regular expressions over the whole HTML are not used.

- Only the attributes listed in the README are read, each mapped to a type (`link`, `image`, `embed`, `media`).
- `srcset` is split with the candidate-splitting part of the HTML standard's srcset algorithm, so commas inside URLs survive.
- Classification is done on the full URL; `UrlReference::$display_url` is rebuilt from scheme, host, port and path only. Rebuilding (rather than cutting the string) guarantees that user info never reaches the output, even when a password contains `?` or `#`.
- Relative URLs are internal and attributed to the site host. They are not resolved against a permalink, so the toolkit never invents absolute URLs.
- No URL is ever requested.

## Batch processing

`PostRepository` issues:

```sql
SELECT ID, post_type, post_status, post_title, post_content
FROM {$wpdb->posts}
WHERE ID > %d AND post_type IN (...) AND post_status IN (...) [AND ID IN (...)]
ORDER BY ID ASC
LIMIT %d
```

and continues with the last ID of the previous batch until a short batch is returned.

Why not `WP_Query`/`get_posts()`:

- They fire `pre_get_posts` and other query filters, so plugins (multilingual, membership, ...) can change the result set. An audit must see what is stored.
- They only support `OFFSET` paging, which gets slower page by page and can skip or repeat rows when content changes during a long scan.
- They build `WP_Post` objects and prime caches the audit does not need, which grows memory on large sites.

Constraints followed for the direct query: `$wpdb` only, the table name from `$wpdb->posts`, every value bound through `$wpdb->prepare()`, `SELECT` only, and an explanation in the code next to the query.

Memory: one batch of `post_content` is held at a time. Summary output holds one entry per distinct key. Detail rows are generated lazily but collected by `ResultFormatter` before anything is printed (rows contain no post content), so a scan that fails part-way prints no partial report.

Consistency: keyset pagination reads each post ID at most once per run, but the scan is not a snapshot. Posts added, updated or deleted while a long audit runs can make the report mix states. Snapshot isolation or locking is intentionally not used in v0.1.0; audits are meant to run on a copy or a quiet site.

Failures: a database error (`$wpdb->last_error`), a failed `prepare()` or a non-array result throws, so a failed query never ends the scan as if there were no more posts. The command exits with code 1 and nothing is printed to STDOUT.

## Read-only design

- No code path in `src/` calls a write API. `tests/Unit/ReadOnlyGuardTest.php` fails the build if one appears (post/option/meta write functions, `$wpdb->query/insert/update/delete/replace`, write SQL keywords, HTTP and file functions, shortcode execution, block rendering, `the_content` filters).
- `tests/Integration/ReadOnlyTest.php` compares checksums of every post row and all post meta before and after running all commands, and logs every query during the commands through the `query` filter, asserting that no write query has a `MigrationToolkit\` class on its call stack. Writes made by WordPress or plugins while booting are separated from the toolkit's own queries this way.
- The toolkit cannot prevent side effects of other code loaded by WordPress; the README therefore says that the toolkit itself performs no write operations, and recommends running on staging first.

## Security and privacy

- **SQL injection**: user input reaches SQL only as bound `prepare()` values. Post types and statuses are additionally validated against the registry before querying.
- **CSV injection**: text cells starting with `=`, `+`, `-`, `@`, tab or carriage return are prefixed with `'` in CSV output only; JSON keeps the original value.
- **Secrets in URLs**: user info, query strings and fragments are removed from displayed URLs (absolute URLs are rebuilt from scheme, host, port and path); summaries show hosts only. Prefixes of two slashes or backslashes in any combination are treated as protocol-relative, as browsers do. URL paths are shown unchanged and are not anonymized, so `--details` reports must still be treated as confidential. Error messages never include URLs found in content.
- **Terminal control characters**: table output shows C0/C1 control characters, DEL and Unicode bidirectional controls as `\xNN` / `\uNNNN`, so post titles or URLs cannot inject ANSI escape sequences or break the table. JSON escapes them itself; CSV keeps values unchanged as data.
- **No network access**: no HTTP requests, no telemetry.
- **Output channels**: reports go to STDOUT, messages to STDERR, so reports can be redirected without mixing in messages.
- **Reports are sensitive**: they can include titles of drafts and private posts and internal host names. The `.gitignore` excludes `*.csv` and `*.log`, and the README warns about handling reports.
- **Development environment**: WordPress is bound to `127.0.0.1`, the database is not published, credentials are local-only examples, and the fixture mu-plugin is not part of the package.

## Design decisions

| Decision | Reason |
|---|---|
| WordPress parsers (`get_shortcode_regex`, `parse_blocks`, `WP_HTML_Tag_Processor`) instead of custom parsers | Results match what WordPress itself would see; less code to maintain |
| Candidate tags + `get_shortcode_regex( $candidates )` | Detects unregistered shortcodes with WordPress' exact grammar |
| `$wpdb` keyset pagination instead of `WP_Query` | Unfiltered, stable and memory-friendly reads (see above) |
| One finder output for summary and details | The two views can never disagree; occurrence totals are identical |
| `Tally` counts posts and occurrences side by side | Prevents mixing the two metrics |
| Composer `autoload.files` bootstrap with a PHP version check written in old syntax | An unsupported runtime gets a warning instead of a fatal error in unrelated WP-CLI commands |
| Refuse to register when a `migration` command already exists | Never silently merge into or override another package's commands |
| PSR-4 file names, WordPress naming otherwise | Composer autoloading for WP-CLI packages; the only WPCS rule excluded for source code is the file name rule (plus exception-message escaping, which does not apply to CLI output) |
| No interfaces, DI container or abstract base classes in `src/` | Three scanners and four commands do not need them; a small `CommandRunner` helper covers the shared plumbing |
| `composer.lock` committed with `config.platform.php = 8.1.99` | Reproducible dev tooling (PHPUnit 10.5 runs on PHP 8.1–8.5); consumers installing the package do not use the lock file |

## Technical constraints

- Unregistered shortcode results are heuristic candidates.
- Blocks registered only in JavaScript appear unregistered.
- `pre`/`code` exclusion for shortcodes is pattern-based; unclosed elements are not excluded.
- Result rows are buffered until the scan finishes (all formats).
- Scans are not snapshots; concurrent edits can make a report mix states.
- Multisite, MariaDB and versions other than those listed in the README have not been verified.
- The registration status depends on the plugins and theme loaded in the environment where the command runs.

## Future: Transform and Validate

**Future** (not implemented, plans may change):

- **Transform** (planned v0.3.0–v0.4.0) would reuse the scanners to locate the content to change and add rule definitions, a dry run with diff output, and only then writes with backup and rollback. Writes would live in a separate, explicitly named layer so the audit commands stay read-only and keep their guard test.
- **Validate** (planned v0.5.0) would compare audit outputs (the JSON reports) from before and after a migration.

v0.1.0 intentionally contains no classes, commands or placeholders for these steps.
