# Development plan and status

## Phase 1 — Foundation

- [x] Establish repository and project documentation.
- [x] Define component boundaries and per-application deployment model.
- [x] Add example configuration and ignore rules.
- [x] Add initial database migration.
- [x] Add PHP bootstrap and component autoloading.
- [x] Add explicit migration runner.
- [x] Add runtime environment checker.

## Phase 2 — Upload engine

- [x] Accept single and multiple PHP uploads.
- [x] Validate upload errors, actual file size, MIME/content, dimensions, and image decoding.
- [x] Require genuine HTTP-uploaded files.
- [x] Generate UUID media IDs and random internal storage keys.
- [x] Store processed image files in private storage.
- [x] Return consistent success and failure results without private paths.

## Phase 3 — Image processing

- [x] Decode and re-encode JPEG, PNG, and WebP using GD.
- [x] Generate small, medium, and large thumbnail variants.
- [x] Retain a processed full-size original.
- [x] Preserve transparency where supported.
- [x] Apply configurable quality and dimension limits.
- [x] Clean up partial files on processing failure.

## Phase 4 — Metadata and lifecycle

- [x] Persist asset and variant metadata using PDO prepared statements.
- [x] Record technical upload events.
- [x] Implement metadata retrieval and listing.
- [x] Implement replacement creation without modifying application relationships.
- [x] Implement explicit deletion of files and metadata.
- [x] Add database transactions and filesystem failure handling.
- [ ] Add automated fault-injection tests for database and filesystem failure cases.

## Phase 5 — Controlled delivery

- [x] Resolve active media by stable media ID.
- [x] Resolve original and configured variant names.
- [x] Stream private files through a PHP delivery object with safe content headers.
- [x] Keep physical paths and storage keys out of browser-facing results.
- [x] Document the consuming application's authorisation hook.
- [ ] Complete production security review against a real hosting configuration.

## Phase 6 — Client integration support

- [x] Add reusable JavaScript upload helper for single and multiple files.
- [x] Add upload progress callback support.
- [x] Document application-owned upload and delivery endpoints.
- [x] Document desktop and mobile integration boundaries.
- [x] Decide not to build a separate gallery dashboard; functional UI testing will occur in the first consuming application.

## Phase 7 — Automated verification and project integration

- [x] Add CI environment with PHP 8.4, GD, PDO MySQL, and MySQL 8.4.
- [x] Add real HTTP upload test endpoints restricted to the test harness.
- [x] Add tests for supported image formats, multiple uploads, oversized/unsupported files, generated variants, delivery, and deletion.
- [x] Obtain a successful GitHub Actions run for the current implementation (run 46269962830; PHP 8.4.28, MySQL 8.4.13).
- [ ] Test replacement and retryable deletion behaviour.
- [ ] Install a copy into the first consuming application and verify its gallery workflow.
- [ ] Resolve integration findings without adding application-specific logic to the component.

## V1 definition of done

A clean PHP application can install the component, run migrations explicitly, configure private storage, upload one or many supported images, receive stable media IDs, retrieve safe metadata, resolve and deliver generated variants through its own authorised PHP endpoint, replace assets without breaking application relationships, and explicitly delete unused media. The component must remain independent of all application business entities.

A successful CI run and a real consuming-application integration test are required before the component is treated as production-ready.
