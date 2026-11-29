# CodexWiki

A lightweight, encryptable, file-first PHP wiki engine. It does not depend on any third-party wiki application; the core is built in-house.

This repository contains the **pure edition** only. The enterprise edition, internal deployment configuration, real keys, and user data are not published here.

## Features

- Pages, revisions, and metadata stored on disk or in a database; file, SQLite, and MySQL drivers
- Optional encryption at rest with AES-256-GCM and post-quantum key encapsulation
- Unified `/api.php` gateway for programmatic reads and writes, with per-IP and per-action rate limits and CSRF enforcement on writes
- 191 interface language packs covering 1,040 interface keys
- Built-in auditor group: report notifications, account/IP bans, CIDR matching, ban markers, and an appeal flow
- Central POST defenses: CSRF, cross-site checks, content-type allowlist, read-only route write blocking, and rate limits
- 19 business extensions and 8 engine extensions, visible and toggleable from the extension manager
- PWA manifest: add to home screen without third-party scripts

## Requirements

- PHP 8.1+ with `mbstring`, `sqlite3`, `curl`, `xml`, and `zlib`
- `gd` with JPEG, PNG, GIF, and WebP support
- Optional MySQL / MariaDB
- Caddy or Nginx + PHP-FPM recommended
- For a temporary demo: `php -S 127.0.0.1:8082 router.php`. Keep `router.php` in the command.

## Installation

1. Extract the source into your site directory and make the root writable
2. Open `install.php` in a browser and complete the site name, administrator, and encryption key steps
3. Sign in with the administrator account
4. Move `Data/`, `Code/`, and `bin/` outside the web root where possible; never expose `Data/` as a static directory

Read-only checks after installation:

```bash
php tools/smoke-test.php
php tools/smoke-test.php https://wiki.example.com
```

To verify a clean install and database drivers:

```bash
tools/test-install.sh
php tools/test-db.php
```

## Unified API

All programmatic reads and writes go through `/api.php`. Do not include scripts under `Code/` directly.

Read actions:

- `ping`
- `siteinfo`
- `health`
- `page.get`
- `page.list`
- `search`
- `history`
- `password.type`

Write actions:

- `page.save`
- `page.delete`

Writes require a signed-in user with the relevant permission and a CSRF token. See [docs/api.md](docs/api.md).

## Security

- Keys live under `Data/Keys/` by default. Back them up off-site; losing the key makes encrypted content unrecoverable.
- Do not expose `Data/` as a static directory in production.
- Report vulnerabilities privately as described in [SECURITY.md](SECURITY.md). Do not open a public issue.

## Release builds

```bash
./tools/build-release.sh pure
./tools/build-release.sh enterprise
```

`pure` is the public open-source build. It excludes internal test scripts, real configuration, databases, keys, backups, and user uploads.  
`enterprise` is for internal deployment only and is not published.

## License

GPL-3.0. See [LICENSE](LICENSE). See [README.zh-CN.md](README.zh-CN.md) for the Chinese documentation.
