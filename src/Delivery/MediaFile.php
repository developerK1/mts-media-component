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
    }

    /**
     * Send the private image file with safe inline-response headers.
     * The consuming application's authorisation check must happen before this method is called.
     */
    public function send(): void
    {
        if (!is_file($this->path) || !is_readable($this->path)) {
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
        header('Content-Length: ' . (string) $actualSize);
        header('Content-Disposition: inline; filename="media-' . $this->mediaId . '-' . $this->variant . '.' . $this->extension() . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=3600, must-revalidate');
        header('ETag: ' . $etag);

        if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim($_SERVER['HTTP_IF_NONE_MATCH']) === $etag) {
            http_response_code(304);
            return;
        }

        readfile($this->path);
    }

    private function extension(): string
    {
        return match ($this->mimeType) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'bin',
        };
    }
}
