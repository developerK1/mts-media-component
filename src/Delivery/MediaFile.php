<?php

declare(strict_types=1);

namespace MTS\Media\Delivery;

use RuntimeException;

final readonly class MediaFile
{
    public function __construct(
        private string $path,
        public string $mediaId,
        public string $variant,
        public string $mimeType,
        public int $fileSize,
    ) {
        if (!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $mediaId)) {
            throw new RuntimeException('Invalid media identifier.');
        }

        if (!preg_match('/^(?:original|[a-zA-Z0-9_-]{1,50})$/D', $variant)) {
            throw new RuntimeException('Invalid media variant.');
        }

        if (!in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw new RuntimeException('Unsupported media content type.');
        }
    }

    /**
     * Send the private image file with safe inline-response headers.
     * The consuming application's authorisation check must happen before this method is called.
     */
    public function send(): void
    {
        if (!is_file($this->path) || !is_readable($this->path) || is_link($this->path)) {
            throw new RuntimeException('The requested media file is no longer available.');
        }

        if (headers_sent()) {
            throw new RuntimeException('Cannot deliver media because response headers have already been sent.');
        }

        $actualSize = filesize($this->path);
        $etagHash = hash_file('sha256', $this->path);
        if ($actualSize === false || !is_string($etagHash)) {
            throw new RuntimeException('The requested media file could not be read.');
        }

        $etag = '"' . $etagHash . '"';
        header('Content-Type: ' . $this->mimeType);
        header('Content-Disposition: inline; filename="media-' . $this->mediaId . '-' . $this->variant . '.' . $this->extension() . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=3600, must-revalidate');
        header('ETag: ' . $etag);

        if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim($_SERVER['HTTP_IF_NONE_MATCH']) === $etag) {
            http_response_code(304);
            return;
        }

        header('Content-Length: ' . (string) $actualSize);
        readfile($this->path);
    }

    private function extension(): string
    {
        return match ($this->mimeType) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        };
    }
}
