# MTS Media Component

A reusable, portable PHP 8.4 component for secure image uploads, image processing, private storage, metadata management, and controlled delivery.

This is a **local component installed separately inside each consuming application**. It is not a central media platform or remote API. Each application uses its own database and private storage directory.

## V1 scope

- JPG, PNG, and WebP uploads.
- Single and multiple uploads.
- 5 MB maximum per image by default (configurable).
- Content-based validation, size and dimension limits, and image decode checks.
- Safe image re-encoding and GD-based image processing.
- Three configured thumbnails: small, medium, and large.
- A separate processed full-size original.
- Unique media identifiers and MySQL metadata persistence.
- Private storage outside the public web root.
- PHP delivery service that resolves media by ID without exposing physical paths.
- Metadata retrieval, replacement creation, and explicit deletion.
- Reusable JavaScript upload helper.
- CLI environment checker and explicit database migration runner.
- Automated HTTP/database integration test harness.

The component intentionally has no application-specific gallery dashboard. The consuming application owns its gallery interface and business relationships.

## Architecture

1. **Consuming application** — authenticates users, checks permissions, receives requests, and owns business relationships (for example, product-to-media links).
2. **MTS Media Component** — validates, processes, stores, retrieves, replaces, and deletes media and technical metadata.
3. **Private storage and delivery** — stores files outside the public web root and streams authorised requests through a PHP delivery endpoint.

The component must not know about product IDs, business IDs, catalogue rules, subscriptions, or application-specific ownership. The consuming application performs those checks before calling media operations.

## Requirements

- PHP 8.4 or newer.
- MySQL 8+ or a tested compatible MariaDB version.
- PDO MySQL, GD with JPEG, PNG, and WebP support, and Fileinfo.
- A writable absolute private storage path outside the public web root.
- HTTPS in production.

## Quick installation

1. Copy this repository into the consuming application as a local component.
2. Copy config/media.example.php to config/media.php and set the private storage path.
3. Configure the consuming application's PDO connection. For the standalone CLI migration, copy config/database.example.php to config/database.php and set its private credentials.
4. Create the target database and a dedicated database user.
5. Run:

   ~~~bash
   php bin/check-environment.php
   php bin/migrate.php
   ~~~

Migrations are explicit CLI operations. They are never run from page loads or uploads.

## Integration

See:
- [Architecture](docs/ARCHITECTURE.md)
- [Installation](docs/INSTALLATION.md)
- [Upload API](docs/UPLOAD_ENGINE.md)
- [Image processing](docs/IMAGE_PROCESSING.md)
- [MyCatalog integration contract](docs/INTEGRATION_GUIDE.md)
- [Development plan](docs/DEVELOPMENT_PLAN.md)

The MyCatalog dashboard and mobile application call their own authenticated backend endpoints. Those endpoints call the local media component. Both clients use the same media records, processing rules, and private storage.

## Development and verification status

The repository now contains the upload pipeline, GD processing, PDO persistence, metadata/lifecycle operations, controlled delivery, the browser upload helper, installation tools, and an HTTP integration test harness.

The GitHub Actions workflow completed successfully on 29 November 2026 (run 46269962830), using PHP 8.4.28, GD, PDO MySQL, and MySQL 8.4.13. The automated HTTP/database integration suite passed upload, validation, variant generation, metadata retrieval, replacement, delivery, multiple uploads, and deletion checks. The component still requires integration and acceptance testing inside its first consuming application, plus additional fault-injection and target-hosting checks, before it should be treated as production-ready.

## Security baseline

- Never trust client filenames, extensions, or browser-supplied MIME types.
- Never place uploaded originals or variants in a publicly browsable directory.
- Generate internal storage names independently of user filenames.
- The consuming application must authorise access before delivery, replacement, or deletion.
- Do not expose absolute storage paths or internal storage keys in API responses or browser markup.
- Keep credentials and environment-specific configuration out of Git.
- Do not deploy the test-only endpoints under tests/http to production.
