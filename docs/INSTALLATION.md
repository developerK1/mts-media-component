# Installation

## Requirements

- PHP 8.4 or newer for CLI and web runtime.
- PDO MySQL.
- GD with JPEG, PNG, and WebP support.
- Fileinfo.
- MySQL 8+ or a tested compatible MariaDB version.
- A writable absolute private media directory outside the public web root.
- HTTPS for production requests.

## Install the component

1. Copy or clone the repository into the consuming application's private component/vendor directory.
2. Copy config/media.example.php to config/media.php.
3. Set storage.root or MEDIA_STORAGE_PATH to an absolute writable directory outside the public web root.
4. Configure the consuming application's PDO connection.
5. Create the database and a dedicated database user. Do not send database passwords to developers or commit them to GitHub.

For standalone migration commands, copy config/database.example.php to config/database.php and enter the database details on the server. This file is ignored by Git.

## Check the environment

From the component root, run:

~~~bash
php bin/check-environment.php
~~~

This checks the PHP version, required extensions, GD format support, database connection, and private storage path/permissions. Resolve any failed check before installation.

## Create the tables

Create the target MySQL database through the hosting panel or database administrator. Then run:

~~~bash
php bin/migrate.php
~~~

The migration runner is CLI-only. It applies pending SQL migration files and records each completed migration. Do not expose it through a public URL and do not run migrations during ordinary page requests.

The MySQL user used for installation needs permission to create and alter the component tables. The runtime application user should have only the permissions required for normal media operations. Where hosting permits, use a separate migration user and runtime user.

## Image upload limits

The default component limit is 5 MB per image. The PHP server must also accept files of at least that size.

Recommended baseline values for a consuming application that permits up to ten images per request:

- upload_max_filesize: at least 6M.
- post_max_size: greater than the combined size of the permitted request (for example, 64M).
- max_file_uploads: at least the configured media maximum.
- memory_limit: sufficient for GD to decode the maximum permitted pixel count and build variants.

PHP limits are server-level limits and may need to be configured through the hosting control panel, PHP selector, .user.ini, or php.ini. The component still performs its own independent 5 MB per-file check.

## Private storage permissions

The storage directory must be outside the public web root. The PHP process must be able to create directories and files under it. The component uses restrictive directory/file permissions where supported.

Do not place private media under public_html, www, htdocs, or another directly browsable web directory. Do not create a symbolic link from a public directory to private storage.

## Application integration

The consuming application supplies its configured PDO connection and media configuration when instantiating the services. Read [INTEGRATION_GUIDE.md](INTEGRATION_GUIDE.md) for upload, metadata retrieval, image delivery, replacement, deletion, and mobile integration examples.

## Production deployment checklist

- [ ] PHP 8.4 or newer is active for both CLI and web requests.
- [ ] PDO MySQL, GD, Fileinfo, and JPEG/PNG/WebP GD support are active.
- [ ] MySQL database exists and migrations have been applied.
- [ ] Runtime database credentials are stored privately on the server.
- [ ] Private storage is outside the public web root and writable by PHP.
- [ ] PHP request size limits accommodate the expected number of images.
- [ ] HTTPS is enabled.
- [ ] The consuming application performs authentication, CSRF checks, and ownership authorisation.
- [ ] Test-only files under tests/http are not deployed as production endpoints.
