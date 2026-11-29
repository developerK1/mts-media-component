<?php

declare(strict_types=1);

namespace MTS\Media\Storage;

use MTS\Media\Exception\MediaUploadException;
use MTS\Media\Processing\GdImageProcessor;
use MTS\Media\Upload\ValidatedImage;

final class PrivateLocalStorage
{
    private string $root;

    /** @param array<string, mixed> $config */
    public function __construct(
        array $config,
        private readonly GdImageProcessor $processor = new GdImageProcessor()
    ) {
        $root = $config['storage']['root'] ?? null;
        if (!is_string($root) || trim($root) === '') {
            throw new MediaUploadException('A private media storage root must be configured.');
        }

        $this->root = rtrim($root, DIRECTORY_SEPARATOR);
        $isAbsolute = str_starts_with($root, DIRECTORY_SEPARATOR)
            || preg_match('/^[A-Za-z]:[\\\\\\/]/', $root) === 1;
        if (!$isAbsolute || $this->root === '' || $this->root === DIRECTORY_SEPARATOR || is_link($this->root)) {
            throw new MediaUploadException('The media storage root must be an absolute, non-symbolic-link path.');
        }
    }

    /**
     * Store a clean re-encoded original and its configured variants.
     *
     * @param array<string, mixed> $config
     * @return array{
     *   storage_key: string,
     *   file_size: int,
     *   width: int,
     *   height: int,
     *   checksum_sha256: string,
     *   variants: array<string, array{storage_key: string, mime_type: string, file_size: int, width: int, height: int}>
     * }
     */
    public function storeProcessed(string $mediaId, ValidatedImage $image, array $config): array
    {
        if (!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $mediaId)) {
            throw new MediaUploadException('The media identifier is invalid.');
        }

        $prefix = substr($mediaId, 0, 2);
        $baseDirectory = $this->root . DIRECTORY_SEPARATOR . $prefix;
        $variantDirectory = $baseDirectory . DIRECTORY_SEPARATOR . $mediaId . '_variants';
        $this->ensureDirectory($baseDirectory);

        $extension = $image->extension;
        $originalKey = $prefix . '/' . $mediaId . '.' . $extension;
        $originalPath = $baseDirectory . DIRECTORY_SEPARATOR . $mediaId . '.' . $extension;

        if (file_exists($originalPath) || is_link($originalPath)) {
            throw new MediaUploadException('A storage collision occurred. Please retry the upload.');
        }

        try {
            $processingResult = $this->processor->process(
                $image->file->temporaryPath,
                $originalPath,
                $variantDirectory,
                $image->mimeType,
                $config
            );

            $variants = [];
            foreach ($processingResult['variants'] as $name => $details) {
                $key = $prefix . '/' . $mediaId . '_variants/' . $name . '.' . $extension;
                $variants[$name] = [
                    'storage_key' => $key,
                    'mime_type' => $image->mimeType,
                    'file_size' => $details['file_size'],
                    'width' => $details['width'],
                    'height' => $details['height'],
                ];
            }

            $checksum = hash_file('sha256', $originalPath);
            if (!is_string($checksum)) {
                throw new MediaUploadException('Could not calculate the processed image checksum.');
            }

            return [
                'storage_key' => $originalKey,
                'file_size' => $processingResult['file_size'],
                'width' => $processingResult['width'],
                'height' => $processingResult['height'],
                'checksum_sha256' => $checksum,
                'variants' => $variants,
            ];
        } catch (\Throwable $exception) {
            $this->removeDirectoryFiles($variantDirectory);
            if (is_file($originalPath)) {
                @unlink($originalPath);
            }
            if ($exception instanceof MediaUploadException) {
                throw $exception;
            }
            throw new MediaUploadException('The processed image could not be stored.');
        }
    }

    /**
     * Resolve an internal storage key to a private file path.
     * The returned path must never be sent to a browser.
     */
    public function existingFilePath(string $storageKey): ?string
    {
        $path = $this->resolveSafePath($storageKey);
        if (!is_file($path) || !is_readable($path) || is_link($path)) {
            return null;
        }

        return $path;
    }

    /**
     * Remove an asset's original and every generated variant.
     * Missing files are treated as already removed, making retries safe.
     *
     * @param array<string, mixed> $asset
     */
    public function deleteAssetFiles(array $asset): void
    {
        $keys = [];
        if (isset($asset['storage_key']) && is_string($asset['storage_key'])) {
            $keys[] = $asset['storage_key'];
        }

        foreach (($asset['variants'] ?? []) as $variant) {
            if (is_array($variant) && isset($variant['storage_key']) && is_string($variant['storage_key'])) {
                $keys[] = $variant['storage_key'];
            }
        }

        foreach (array_unique($keys) as $key) {
            $path = $this->resolveSafePath($key);
            if (is_file($path) && !unlink($path)) {
                throw new MediaUploadException('Could not remove a stored media file.');
            }
        }

        if (isset($asset['media_id'], $asset['storage_key'])) {
            $mediaId = (string) $asset['media_id'];
            if (!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $mediaId)) {
                throw new MediaUploadException('Invalid media identifier during storage cleanup.');
            }
            $prefix = substr($mediaId, 0, 2);
            $variantDirectory = $this->root . DIRECTORY_SEPARATOR . $prefix . DIRECTORY_SEPARATOR . $mediaId . '_variants';
            $baseDirectory = $this->root . DIRECTORY_SEPARATOR . $prefix;
            if (is_dir($variantDirectory) && !is_link($variantDirectory)) {
                @rmdir($variantDirectory);
            }
            if (is_dir($baseDirectory) && !is_link($baseDirectory)) {
                @rmdir($baseDirectory);
            }
        }
    }

    /** @param array<string, mixed> $stored */
    public function deleteStoredResult(array $stored, ?string $mediaId = null): void
    {
        $asset = [
            'media_id' => $mediaId,
            'storage_key' => $stored['storage_key'] ?? null,
            'variants' => $stored['variants'] ?? [],
        ];
        $this->deleteAssetFiles($asset);
    }

    public function deleteByStorageKey(string $storageKey): void
    {
        $path = $this->resolveSafePath($storageKey);
        if (is_file($path) && !unlink($path)) {
            throw new MediaUploadException('Could not remove a stored media file.');
        }
    }

    private function ensureDirectory(string $directory): void
    {
        if (is_link($directory)) {
            throw new MediaUploadException('Private media storage cannot use symbolic-link directories.');
        }

        if (is_dir($directory)) {
            return;
        }

        if (!mkdir($directory, 0750, true) && !is_dir($directory)) {
            throw new MediaUploadException('Could not create a private media storage directory.');
        }
        @chmod($directory, 0750);
    }

    private function removeDirectoryFiles(string $directory): void
    {
        if (!is_dir($directory) || is_link($directory)) {
            return;
        }

        foreach (glob($directory . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
            if (is_link($file)) {
                @unlink($file);
            } elseif (is_file($file)) {
                @unlink($file);
            }
        }
        @rmdir($directory);
    }

    private function resolveSafePath(string $storageKey): string
    {
        $pattern = '#^[a-f0-9]{2}/[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}(?:_variants/[a-zA-Z0-9_-]{1,50})?\.(?:jpg|png|webp)$#D';
        if (!preg_match($pattern, $storageKey)) {
            throw new MediaUploadException('Invalid media storage key.');
        }

        $parts = explode('/', $storageKey);
        $current = $this->root;
        foreach (array_slice($parts, 0, -1) as $part) {
            $current .= DIRECTORY_SEPARATOR . $part;
            if (is_link($current)) {
                throw new MediaUploadException('Symbolic links are not allowed in private media storage.');
            }
        }

        return $this->root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $storageKey);
    }
}
