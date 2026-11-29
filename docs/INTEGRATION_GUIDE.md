# MTS Media Component — MyCatalog integration contract

## Purpose

MyCatalog integrates the reusable MTS Media Component as a local PHP dependency. It does not call a central MTS media server. MyCatalog keeps its own database, user permissions, business records, and private media storage.

## Responsibility boundary

### MyCatalog owns

- Authentication, authorisation, CSRF protection, and tenant/business ownership checks.
- Vehicle, product, listing, and other catalogue records.
- Application relationship tables such as product_media or vehicle_media.
- Gallery ordering, primary-image selection, and subscription-based image limits.
- The dashboard and mobile user interfaces.
- Deciding when a media item is no longer referenced by any application record.

### MTS Media Component owns

- Upload validation and processing.
- JPEG, PNG, and WebP re-encoding using GD.
- Three configured thumbnail variants and the processed full-size image.
- Technical media metadata and processing logs.
- Private file storage.
- Metadata retrieval, controlled file resolution, replacement creation, and deletion of its own media records and files.

The component must not know product IDs, vehicle IDs, business IDs, subscription plans, or MyCatalog user identities.

## Deployment model

Each consuming application has:
- A local copy of the component source.
- Its own media tables in its configured MySQL database.
- Its own private storage root outside the public web root.
- Its own application configuration and credentials.

The MTS repository is the distributable source code. Production credentials, application data, and uploaded files never belong in GitHub.

## Requirements

- PHP 8.4 or newer.
- MySQL 8+ or a tested compatible MariaDB version.
- PDO MySQL, GD with JPEG/PNG/WebP support, and Fileinfo.
- A writable absolute storage directory outside the public web root.
- HTTPS for production browser-to-application requests.

## Installation

1. Copy the component into the consuming application or install it as a local package.
2. Copy config/media.example.php to config/media.php.
3. Copy config/database.example.php to config/database.php, or adapt the installer to use the application's existing PDO connection.
4. Set the private absolute storage path.
5. Run php bin/check-environment.php.
6. Create the database and a dedicated database user with only the permissions needed by the application and migrations.
7. Run php bin/migrate.php explicitly from the component root.

Migrations must never run as a side effect of a page request or upload.

## Upload integration

MyCatalog must authorise the user and target business record before calling the component. It must also validate its CSRF token and enforce its own gallery or subscription limits.

~~~php
<?php

require_once __DIR__ . '/path-to-component/bootstrap.php';

use MTS\Media\Upload\MediaUploadService;

// These are supplied by MyCatalog after its normal authentication checks.
$pdo = $myCatalogPdo;
$mediaConfig = require __DIR__ . '/path-to-component/config/media.php';

// Check the session, CSRF token, user permissions, and ownership of the
// product or vehicle BEFORE invoking the media component.
$uploader = new MediaUploadService($pdo, $mediaConfig);

$result = $uploader->upload($_FILES['image'] ?? []);
header('Content-Type: application/json; charset=utf-8');
echo json_encode($result, JSON_THROW_ON_ERROR);
~~~

The response returns a stable media_id and safe metadata. It does not return physical storage paths or internal storage keys.

For multiple files, the consuming endpoint passes the PHP $_FILES['images'] structure to uploadMany(). The component can return partial success per file; the application decides whether to keep successful uploads or clean them up when the overall business operation fails.

## Application relationship handling

After upload, MyCatalog stores the returned media ID in its own relationship table. Example:

~~~sql
CREATE TABLE product_media (
    product_id BIGINT UNSIGNED NOT NULL,
    media_id CHAR(36) NOT NULL,
    display_order INT UNSIGNED NOT NULL DEFAULT 0,
    is_primary TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (product_id, media_id),
    KEY idx_product_media_order (product_id, display_order)
);
~~~

This is an illustrative MyCatalog-owned table. It is not created by the media component.

## Gallery display and image delivery

The application constructs its own delivery endpoint. Before resolving media, that endpoint must establish that the current user may view the associated application record.

~~~php
use MTS\Media\Delivery\MediaDeliveryService;

$delivery = new MediaDeliveryService($pdo, $mediaConfig);
$file = $delivery->resolve($mediaId, $variant ?? 'large');

if ($file === null) {
    http_response_code(404);
    exit;
}

$file->send();
~~~

The example intentionally omits the application-specific authorisation check. MyCatalog must perform that check before resolving or sending the image. Do not expose private storage paths or keys in HTML, JavaScript, JSON, or public URLs.

Supported delivery variants are original and the configured variant names, initially small, medium, and large.

## Replacement workflow

Replacement must preserve MyCatalog's ownership of relationship data:

1. Confirm the user may edit the relevant product or vehicle.
2. Call MediaLibrary::replace($oldMediaId, $_FILES['image']).
3. The component creates and registers a new media asset, returning its new media ID and the old ID it replaces.
4. MyCatalog updates its own relationship to point to the new media ID.
5. Only after that relationship update succeeds, MyCatalog calls MediaLibrary::delete($oldMediaId), provided no other MyCatalog record uses the old media.

The component does not update MyCatalog relationship rows and does not automatically delete the old media during replacement.

## Deletion workflow

Before deleting media, MyCatalog must verify that no remaining application relationship references the media ID. Then call MediaLibrary::delete($mediaId).

The component marks the media as deleting, removes its original and variants, and removes the metadata record. A failed file deletion is retained as a retryable failed state rather than being reported as successful.

## Mobile integration

The MyCatalog mobile application calls the same authenticated MyCatalog backend endpoints as the dashboard. The mobile app does not access private storage directly and does not process images independently. MyCatalog applies the same ownership, subscription, and gallery rules for both clients.

## Failure handling

- Upload success is returned only after file processing and metadata persistence both succeed.
- If metadata persistence fails after files are written, the component attempts to remove those files.
- Multi-file uploads return an individual result for each file.
- A failed replacement leaves the old asset untouched.
- An old asset is deleted only after the consuming application has successfully changed its own relationship.
- Delivery returns no file when the ID is invalid, inactive, missing, or the requested variant is unknown.

## Non-goals

The component is not a user-management system, CDN, public image-hosting service, central MTS media API, product catalogue, order system, or subscription manager. It does not decide business ownership or automatically clean application-specific orphan records.
