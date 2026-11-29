<?php

declare(strict_types=1);

namespace MTS\Media;

use PDO;
use MTS\Media\Database\MediaRepository;
use MTS\Media\Exception\MediaUploadException;
use MTS\Media\Storage\PrivateLocalStorage;
use MTS\Media\Upload\MediaUploadService;
use MTS\Media\Upload\UploadResult;
use Throwable;

final class MediaLibrary
{
    private MediaRepository $repository;
    private PrivateLocalStorage $storage;
    private MediaUploadService $uploader;

    /** @param array<string, mixed> $config */
    public function __construct(private readonly PDO $pdo, private readonly array $config)
    {
        $this->repository = new MediaRepository($pdo);
        $this->storage = new PrivateLocalStorage($config);
        $this->uploader = new MediaUploadService($pdo, $config);
    }

    /** @return array<string, mixed>|null */
    public function get(string $mediaId): ?array
    {
        $asset = $this->repository->findActiveAsset($mediaId);
        return is_array($asset) ? $this->publicMetadata($asset) : null;
    }

    /** @return list<array<string, mixed>> */
    public function list(int $limit = 50, int $offset = 0): array
    {
        $items = $this->repository->listActiveAssets($limit, $offset);
        return array_map(fn (array $item): array => $this->publicMetadata($item), $items);
    }

    /**
     * Create a replacement asset without deleting the old one.
     *
     * The consuming application must first update its own relationship to the new
     * media ID, then call delete() for the previous ID. The component never edits
     * application-owned relationship tables.
     *
     * @param array<string, mixed> $phpFile
     */
    public function replace(string $oldMediaId, array $phpFile): UploadResult
    {
        if ($this->repository->findActiveAsset($oldMediaId) === null) {
            return UploadResult::failure('The media item to replace could not be found.');
        }

        $result = $this->uploader->upload($phpFile);
        if (!$result->success || !is_array($result->media)) {
            return $result;
        }

        return UploadResult::success(array_merge(
            $result->media,
            ['replaces_media_id' => $oldMediaId]
        ));
    }

    /**
     * Delete media files and metadata after the consuming application has
     * confirmed that no application records still reference the media ID.
     */
    public function delete(string $mediaId): bool
    {
        $asset = $this->repository->findAssetById($mediaId);
        if (!is_array($asset)) {
            return false;
        }

        $this->repository->setStatus($mediaId, 'deleting');

        try {
            $this->storage->deleteAssetFiles($asset);
        } catch (Throwable $exception) {
            try {
                $this->repository->setStatus($mediaId, 'delete_failed');
                $this->repository->recordEvent(
                    $mediaId,
                    'delete_failed',
                    'Media files could not all be removed.',
                    []
                );
            } catch (Throwable) {
                // Preserve the original deletion failure.
            }

            throw new MediaUploadException('Media deletion could not be completed. It can be retried.', 0, $exception);
        }

        $this->repository->deleteAssetRecord($mediaId);
        $this->repository->recordEvent(
            null,
            'deleted',
            'Media asset and stored files were deleted.',
            ['media_id' => $mediaId]
        );

        return true;
    }

    /** @param array<string, mixed> $asset @return array<string, mixed> */
    private function publicMetadata(array $asset): array
    {
        $variants = [];
        foreach (($asset['variants'] ?? []) as $variant) {
            $variants[(string) $variant['variant_name']] = [
                'mime_type' => $variant['mime_type'],
                'file_size' => (int) $variant['file_size'],
                'width' => (int) $variant['width'],
                'height' => (int) $variant['height'],
            ];
        }

        return [
            'media_id' => $asset['media_id'],
            'original_name' => $asset['original_name'],
            'mime_type' => $asset['mime_type'],
            'extension' => $asset['file_extension'],
            'file_size' => (int) $asset['file_size'],
            'width' => (int) $asset['width'],
            'height' => (int) $asset['height'],
            'created_at' => $asset['created_at'],
            'variants' => $variants,
        ];
    }
}
