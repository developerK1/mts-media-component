# Upload engine and public API

## Security responsibility

The upload engine is a backend component. The consuming application must authenticate the request, validate its CSRF token, and check application-specific permissions before invoking it.

The component accepts PHP upload arrays and independently verifies that the file arrived through a genuine HTTP upload. Do not weaken the is_uploaded_file check for production use.

## Initialisation

The application supplies its existing PDO connection and its private media configuration:

~~~php
require_once '/path/to/mts-media-component/bootstrap.php';

$mediaConfig = require '/path/to/mts-media-component/config/media.php';
$uploader = new \MTS\Media\Upload\MediaUploadService($pdo, $mediaConfig);
~~~

The component does not open another database connection when the application supplies PDO.

## Single upload

~~~php
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_FILES['image'])) {
    http_response_code(400);
    exit('Invalid upload request.');
}

// Authenticate, check CSRF, and confirm ownership/permission before this call.
$result = $uploader->upload($_FILES['image']);

header('Content-Type: application/json; charset=utf-8');
echo json_encode($result, JSON_THROW_ON_ERROR);
~~~

## Multiple uploads

The HTML form must use multipart/form-data and a multiple file input named images[].

~~~php
$results = $uploader->uploadMany($_FILES['images'] ?? []);
echo json_encode($results, JSON_THROW_ON_ERROR);
~~~

Each file receives an individual result. A multi-upload request may therefore contain both successful and failed entries. The consuming application decides whether its business operation should keep the successful media items.

## Success response

A successful response contains:
- media_id — the stable UUID media identifier.
- original_name — a sanitised display name.
- mime_type and extension.
- file_size, width, and height for the processed full-size image.
- variants — safe metadata for small, medium, and large variants.

The response never includes storage_key, an absolute filesystem path, or server credentials.

Example shape:

~~~json
{
  "success": true,
  "media": {
    "media_id": "00000000-0000-4000-8000-000000000000",
    "original_name": "vehicle-front.jpg",
    "mime_type": "image/jpeg",
    "extension": "jpg",
    "file_size": 184230,
    "width": 2400,
    "height": 1600,
    "variants": {
      "small": {"mime_type": "image/jpeg", "file_size": 12000, "width": 160, "height": 107},
      "medium": {"mime_type": "image/jpeg", "file_size": 36000, "width": 320, "height": 213},
      "large": {"mime_type": "image/jpeg", "file_size": 95000, "width": 640, "height": 427}
    }
  },
  "error": null
}
~~~

The IDs and file-size numbers above are illustrative only.

## Browser upload helper

The component includes resources/js/media-uploader.js. It sends files to an application-owned endpoint and supports upload progress callbacks. It does not bypass application authentication or call a central MTS server.

- uploadMedia(file, options) submits one image using the image field by default.
- uploadMediaFiles(files, options) submits grouped images using the images[] field by default.

The application supplies the endpoint URL and CSRF token. Its PHP endpoint calls MediaUploadService.

## Related services

- MediaLibrary provides get(), list(), replace(), and delete().
- MediaDeliveryService resolves an active media ID and variant to a MediaFile.
- MediaFile::send() streams the resolved private file with safe image headers.

See docs/INTEGRATION_GUIDE.md for full examples and the ordering required for replacement/deletion.
