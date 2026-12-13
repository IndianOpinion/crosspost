# Changelog

All notable changes to this project are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Changed

- README: the Composer install now works while the Packagist listing is pending. It adds the GitHub repository as a `vcs` source with `"no-api": true`, so no GitHub token is needed, and gives the steps that put the plugin in the site's plugins folder rather than `vendor/`: allowing and requiring `composer/installers`, and `installer-paths` when `composer.json` is not in the WordPress root (#7).

### Fixed

- X weighted count: keycap sequences (`1️⃣`, `#️⃣`, `*️⃣`, and the form without U+FE0F) and text-default emoji followed by U+FE0F (`©️`, `®️`, `™️`, `‼️` and the like) now count 2, as on X, instead of 3 to 6. A grapheme that only starts like an emoji (an emoji followed by a combining accent or U+FE0E) is now counted code point by code point. The class docblock now names the real fixture file (#9).
- Without the intl extension, adjacent emoji are counted one by one again. With PCRE 10.42, `\X` kept them in one cluster, so `😷👾😡` counted 1 grapheme for Bluesky and Mastodon instead of 3, and 2 for X instead of 6. The fallback now splits a cluster before a pictograph that does not follow a zero width joiner.

### Security

- The Mastodon instance URL and the Bluesky service URL are refused, at save and before any request, when the host is or resolves to a loopback, private, link-local or reserved address, so the token or app password is never sent to an internal service. Requests also set WordPress's `reject_unsafe_urls`, so a public host cannot redirect the plugin to a private one. `CROSSPOST_ALLOW_LOCAL_HOSTS` or the `crosspost_allow_local_hosts` filter allows a self-hosted instance on a private network (#21).

## [0.1.0] - 2026-11-19

### Added

- Announce a post's first publication on X, Threads, Bluesky and Mastodon through each network's official API, one adapter per network behind one interface.
- Per-network templates with placeholders, length handling by each network's own counting rule, and shortening that never cuts a link or a grapheme.
- Image handling per network: selection, resizing and re-encoding to a temporary copy, alt text, upload or public URL, Bluesky link cards, text-only fallback.
- Retry queue with backoff, error classification, and reconciliation of uncertain posts (idempotency key, record key, or listing); X posts with an unknown outcome wait for a person.
- Per-network daily cap over a rolling day, spacing, 429 cooldown, per-network switch (off by default) and a global kill switch, also as a constant.
- Preview confirmation before a network can be switched on, and a first post review that applies again after 90 days without a post.
- Scrubbed log of every attempt, admin notices, settings, queue and log screens, block editor panel and classic meta box, REST routes for the panel, WP-CLI commands.
- Schema check that adds columns `dbDelta` skipped and refuses to send while any is missing.
- Uninstall that removes local data only.

### Security

- Only an administrator's "post now" skips the first post review; an author's, or one made by code without a user, waits for it.
- The public address check for Threads image URLs refuses IPv6 addresses that carry a private IPv4 address, and special-purpose ranges.
- The Bluesky service URL must use HTTPS wherever it comes from.

[Unreleased]: https://github.com/IndianOpinion/crosspost/compare/v0.1.0...HEAD
[0.1.0]: https://github.com/IndianOpinion/crosspost/releases/tag/v0.1.0
