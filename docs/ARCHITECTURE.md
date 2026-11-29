# Architecture and component boundaries

## Deployment model

Each application receives its own local copy of this component, its own media tables in that application's configured database, and its own private media storage directory. There is no central MTS media database, shared media API, or cross-application file store.

## Responsibility boundaries

### Consuming application

- Authenticates the current user.
- Checks whether that user may upload, view, replace, or delete media for the relevant application record.
- Receives the HTTP request and passes uploaded file data to the component.
- Stores application-specific relationships, such as product_media.
- Decides gallery ordering, primary-image selection, subscription limits, and presentation.
- Decides when a media item is no longer needed under its business rules.
- Performs authorisation before resolving a file for delivery.

### Media component

- Validates upload status, actual content, MIME type, size, dimensions, and decodability.
- Generates opaque UUID media IDs and random internal storage keys.
- Re-encodes images using GD and creates configured variants.
- Stores processed files under a private storage root.
- Persists technical asset and variant metadata using the supplied PDO connection.
- Records technical upload, processing, and deletion events.
- Retrieves safe metadata by media ID.
- Resolves an active media ID and variant to a private file for controlled delivery.
- Creates replacement assets and deletes its own files and metadata.

## Upload lifecycle

1. Browser submits one or more files to the consuming application's endpoint.
2. Application authenticates the request and checks application-specific permissions and CSRF protections.
3. Application calls the component upload service with the PHP upload data and its PDO connection.
4. Component validates actual content; it does not trust filenames or browser MIME headers.
5. Component decodes and re-encodes the image, creates three configured thumbnail variants, and writes files using generated storage keys.
6. Component begins a database transaction and records the asset, variants, and upload event.
7. Component commits the metadata and returns a structured result with a stable media ID and safe metadata only.
8. Application stores its own relationship to the media ID.
9. Browser requests an image through the application's PHP delivery endpoint. Application checks access before the component resolves and streams the private file.

If metadata persistence fails after file creation, the component attempts to remove the newly written files. Upload success is not returned before both file storage and database persistence complete.

## Database ownership

The component owns only:
- media_schema_migrations
- media_assets
- media_variants
- media_upload_logs

The consuming application owns all relationship and business tables. For example, MyCatalog may create product_media(product_id, media_id, display_order). That table is not part of this component.

The component receives an existing configured PDO connection. It does not create a central database, open a new connection during ordinary page requests, or silently run migrations.

## Storage rules

- Store processed originals and variants outside the public web root.
- Persist relative storage keys, never absolute host paths in database records.
- Generate storage keys server-side; never use client filenames as storage paths.
- Resolve stored paths only after validating the generated key format.
- Reject symbolic-link storage roots and path directories used within the media tree.
- Do not commit uploaded files, secrets, or production configuration to Git.
- A delivery URL is a locator, not permanent identity. The media ID is the stable identifier.

## Replacement and deletion

Replacement is deliberately coordinated with the consuming application:

1. Component creates a new media asset and returns its new media ID.
2. Consuming application updates its own relationship to the new ID.
3. Consuming application confirms the old media ID is no longer referenced.
4. Component deletes the old files and metadata.

The media component never updates or guesses application relationships.

Deletion marks the asset as deleting before removing files. If file removal fails, the asset is marked delete_failed so the operation can be retried. Missing files are treated as already removed.

## Security boundary

The component is not an authorisation system. The consuming application must check permissions before calling upload, delivery, replacement, or deletion operations. The component performs the technical operation after that check.

Application-specific retention policies and orphan cleanup remain the responsibility of the consuming application. Temporary files and partial outputs created during a failed upload are cleaned up by the component.
