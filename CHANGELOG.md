# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.1.0] - 2026-12-03

### Added

- `wp migration audit`: single-pass summary of content formats (empty, classic, block), shortcodes, unregistered shortcode candidates, unregistered blocks and external URLs, counted as posts; per-post report with `--details`.
- `wp migration shortcodes scan`: shortcode tags with post and occurrence counts and registration status; `--unregistered` and `--tag` filters.
- `wp migration blocks scan`: block names including nested blocks with post and occurrence counts and server-side registration status; `--unregistered`, `--namespace` and `--block` filters.
- `wp migration urls scan`: hosts referenced from `a`, `img`, `iframe`, `video`, `audio` and `source` attributes, internal/external classification; `--domain`, `--external` and `--type` filters. User info, query strings and fragments are removed from displayed URLs.
- Common options `--post_type`, `--post_status`, `--post_id`, `--format` (table, csv, json), `--batch-size` and `--details`, with input validation.
- Keyset-paginated, read-only post retrieval.
- CSV formula injection protection.
- Control characters (ANSI escape sequences, C0/C1 controls, bidirectional overrides) in table output are shown as visible escapes.
- A database error at any point of a scan exits with code 1 and prints no partial report.
- Docker Compose development environment, fixture and benchmark scripts, PHPUnit unit and integration tests, PHPCS configuration and GitHub Actions workflow.
