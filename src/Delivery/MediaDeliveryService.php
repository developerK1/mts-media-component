<?php

declare(strict_types=1);

namespace MTS\Media\Delivery;

use PDO;
use MTS\Media\Database\MediaRepository;
use MTS\Media\Storage\PrivateLocalStorage;

final class MediaDeliveryService
{
    private MediaRepository $repository;
    private PrivateLocalStorage $storage;

    /** @param array<string, mixed> $config */
    public function __construct(PDO $pdo, array $config)
    {
        $this->repository = new MediaRepository($pdo);
        $this->storage = new PrivateLocalStorage($config);
    }

    /**
     * Resolve an active media ID and an approved variant to a private file.
     *
     * The consuming application must authorise the request before calling this method.
     * Pass "original" for the processed full-size image.
     */
    public function resolve(string $mediaId, string $variant = 'original'): ?MediaFile
    {
        if (!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $mediaId)) {
            return null;
        }

        $asset = $this->repository->findActiveAsset($mediaId);
        if (!is_array($asset)) {
            return null;
        }

        if ($variant === 'original') {
            $storageKey = (string) $asset['storage_key'];
            $mimeType = (string) $asset['mime_type'];
            $fileSize = (int) $asset['file_size'];
        } else {
            $selected = null;
            foreach ($asset['variants'] as $item) {
                if (($item['variant_name'] ?? null) === $variant) {
                    $selected = $item;
                    break;
                }
            }

            if (!is_array($selected)) {
                return null;
            }

            $storageKey = (string) $selected['storage_key'];
            $mimeType = (string) $selected['mime_type'];
            $fileSize = (int) $selected['file_size'];
        }

        $path = $this->storage->existingFilePath($storageKey);
        if ($path === null) {
            return null;
        }

        return new MediaFile($path, $mediaId, $variant, $mimeType, $fileSize);
    }
}
