# Changelog

All notable changes to this project are documented here.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.0.9] - 2026-12-23

### Changed

- Updated Laravel Framework to 13.46.0, Passport to 13.14.0 and Laravel MCP to 1.4.0.
- Updated development dependencies and GitHub Actions.
- Renamed the Turkish README to BENIOKU.md and refreshed the README badges.

## [1.0.8] - 2026-12-22

### Added

- OCI ownership label and tag-based publication to the MCP Registry.
- Glama listing and an OAuth test for read-only account discovery.

## [1.0.7] - 2026-12-02

### Security

- Message moves and permanent deletion now affect only the selected UIDs. Operations that require
  UID-scoped deletion fail before changing the mailbox if the IMAP server does not advertise that capability.
- IMAP connections block private, loopback and other special-purpose IP addresses by default.
  If you already use an internal IMAP server, add its exact host and port to `IMAP_ALLOWED_ENDPOINTS` before
  upgrading. See the [administrator guide](https://github.com/bahricanli/imap-mcp/blob/v1.0.7/docs/admin.md#access-to-internal-imap-servers).
- Changing your password invalidates other browser sessions and keeps the current session open.

### Fixed

- `get-email` fetches only the text parts needed for the message body and gets attachment names,
  MIME types and sizes from IMAP metadata.

### Changed

- Updated Laravel MCP to 1.3.0, Laravel Framework to 13.45.0, and related dependencies including Symfony 8.2.
- Updated CodeQL Action to 4.39.5, retaining full commit SHA pins.
- The PHP `sockets` extension is required for hostname resolution and is included in the Docker image.

## [1.0.6] - 2026-12-01

### Changed

- Updated `laravel/mcp` to 1.2.1 and `laravel/framework` to 13.44.1, including related
  Guzzle, email-validator, prompts, CommonMark and dotenv dependency updates.
- Updated development dependencies: `phpunit/phpunit` 13.4.8 and `laravel/pao` 1.1.6.
- Updated CodeQL Action to 4.39.4 and OpenSSF Scorecard Action to 2.6.0, retaining full commit SHA pins.

## [1.0.5] - 2026-11-18

### Added

- The web UI footer shows the running version next to the app name. The version now lives in one place,
  `MailServer::VERSION`, which also feeds the MCP server version and `config('app.version')`.

## [1.0.4] - 2026-11-18

### Changed

- Dependency updates: `laravel/passport` 13.12.0, `laravel/tinker` 3.2.0, `laravel/framework` 13.43.0,
  `guzzlehttp/guzzle` 8.5.2, `monolog/monolog` 3.13.0, `ramsey/uuid` 4.10.0, `firebase/php-jwt` 7.2.2 and
  `symfony/polyfill-php85` 1.44.0.
- GitHub Actions updated to their latest releases (still pinned to commit SHAs).

## [1.0.3] - 2026-11-17

### Changed

- **License changed from MIT to GPL-3.0-or-later.** `LICENSE`, `composer.json`, the README and the home page
  footer say so. Versions up to 1.0.2 stay available under the MIT license.
- The Docker image is built on a `serversideup/php:8.4-fpm-nginx` base pinned by digest; GitHub Actions are
  pinned to commit SHAs.
- `.github` is no longer excluded from source archives.

### Added

- A GitHub release is created automatically for each version tag, with notes from this file.
- Dependabot keeps GitHub Actions, Composer, npm and the Docker base image up to date; a CodeQL workflow and
  OpenSSF Scorecard run in CI.
- README badges and a GitHub Sponsors link.

## [1.0.2] - 2026-11-14

### Added

- `mirror-dockerhub` workflow: copies a published GHCR version to Docker Hub without rebuilding.

### Changed

- New logo and favicon; the home page, panel, login and consent screens show the logo and the name `imap-mcp`
  instead of "Mail MCP".
- Documentation screenshots show the new logo.

### Fixed

- Docker Hub repository is `bahricanli/imap-mcp`; CI no longer derives it from the login user name.

## [1.0.1] - 2026-11-14

### Changed

- `composer.lock` is now committed, so every build of a tag installs the same dependency versions.
- PHP 8.4 or newer is required (`config.platform.php` = 8.4.1), matching the Docker image.
- Updated dependencies to their latest versions and raised the minimum constraints in `composer.json`:
  Laravel 13.42, laravel/mcp 1.2, laravel/tinker 3.1, Symfony 8.1, PHPUnit 13.4 (dev).

### Security

- `phpseclib/phpseclib` must be 4.0.3 or newer (`conflict` in `composer.json`, GHSA-w3p9-g4p2-h3rr).
  This keeps `laravel/passport` on 13.10.0, because 13.11.0 requires exactly the vulnerable phpseclib 4.0.1.

## [1.0.0] - 2026-11-14

First public release.

### Added

- MCP server at the root URL, protected with OAuth 2.1 (Passport, PKCE, Dynamic Client Registration).
- Read tools: `list-accounts`, `list-folders`, `search-emails`, `get-email`. Reading never marks messages as seen.
- Write tools, per account and off by default: `create-folder`, `move-emails`, `flag-emails`,
  `delete-emails`, `delete-folder`, and `move_to` / `mark_seen` on `get-email`.
- Server-side safeguards: delete moves to Trash, permanent delete only inside Trash, system and non-empty
  folders cannot be deleted, at most 50 messages per call, every write is logged.
- Web panel under `/panel`: mail accounts with connection test, connected apps with disconnect, password
  change, user administration for admins.
- Consent screen that needs no Vite build.
- Introduction page for browser visitors at the root URL.
- MIME-encoded subjects and sender names are decoded; search results are sorted newest first.
- Artisan commands: `mail:create-user`, `mail:add-account`, `mail:set-write`.
- Docker image (`serversideup/php` with nginx + PHP-FPM) for amd64 and arm64, published to GHCR and Docker Hub
  on version tags, with a smoke test in CI.
- `docker-compose.yml` (build from source) and `docker-compose.release.yml` (pre-built image).
- The container refuses to start without `APP_KEY` or with `APP_PORT=9000`.
- English and Turkish documentation.

[Unreleased]: https://github.com/bahricanli/imap-mcp/compare/v1.0.9...HEAD
[1.0.9]: https://github.com/bahricanli/imap-mcp/compare/v1.0.8...v1.0.9
[1.0.8]: https://github.com/bahricanli/imap-mcp/compare/v1.0.7...v1.0.8
[1.0.7]: https://github.com/bahricanli/imap-mcp/compare/v1.0.6...v1.0.7
[1.0.6]: https://github.com/bahricanli/imap-mcp/compare/v1.0.5...v1.0.6
[1.0.5]: https://github.com/bahricanli/imap-mcp/compare/v1.0.4...v1.0.5
[1.0.4]: https://github.com/bahricanli/imap-mcp/compare/v1.0.3...v1.0.4
[1.0.3]: https://github.com/bahricanli/imap-mcp/compare/v1.0.2...v1.0.3
[1.0.2]: https://github.com/bahricanli/imap-mcp/compare/v1.0.1...v1.0.2
[1.0.1]: https://github.com/bahricanli/imap-mcp/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/bahricanli/imap-mcp/releases/tag/v1.0.0
