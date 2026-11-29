# Image processing

## GD processing pipeline

For each accepted image, the processor:

1. Confirms that the server GD build supports the detected JPEG, PNG, or WebP format.
2. Checks image dimensions and the configured pixel-count ceiling.
3. Decodes the image using GD.
4. Re-encodes a sanitised full-size image. Metadata not represented by the decoded pixel data is not copied through.
5. Generates three configured thumbnails: small, medium, and large.
6. Preserves transparency for PNG and WebP. JPEG output uses a white background.
7. Avoids upscaling smaller source images.
8. Removes partially written output files if processing fails.

## Default outputs

The component retains a processed full-size original and creates the following three variants:

| Output | Maximum fit box |
|---|---:|
| small | 160 × 160 |
| medium | 320 × 320 |
| large | 640 × 640 |
| original | Source dimensions, subject to validation limits |

The variants are fitted inside each box while preserving their aspect ratio. They are not cropped. A source image smaller than a configured box is not enlarged.

The maximum box sizes and image quality settings are configurable in config/media.php.

## File formats and quality

The processed original and variants retain the detected source format:
- JPEG uses configurable JPEG quality.
- PNG uses configurable PNG compression.
- WebP uses configurable WebP quality.

The defaults are in config/media.example.php. The default pixel ceiling is configurable. Hosting memory limits may require a lower ceiling for constrained shared-hosting environments.

## Upload size and dimensions

The default maximum upload size is 5 MB per image. The server-side component checks actual file size. It does not trust the size reported by the browser.

Maximum width, height, and total pixels are also checked before GD decoding. The consuming application's PHP configuration must allow the intended request size, particularly when multiple images are submitted together.

## Private storage layout

Files are stored under the configured private root, for example:

~~~text
private-media-storage/
└── ab/
    ├── <media-uuid>.jpg
    └── <media-uuid>_variants/
        ├── small.jpg
        ├── medium.jpg
        └── large.jpg
~~~

This directory must be outside the public web root. Storage keys are internal database values and are never returned to browser clients.

## Delivery boundary

The browser must request images through a PHP delivery endpoint in the consuming application. The application checks authorisation and then uses MediaDeliveryService to resolve the media ID and the requested variant. Physical paths are never exposed.
