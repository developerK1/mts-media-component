<?php

declare(strict_types=1);

namespace MTS\Media\Database;

use PDO;
use RuntimeException;
use Throwable;

final class MediaRepository
{
    public function __construct(private readonly PDO $pdo)
    {
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    }

    /**
     * Persist an asset, its variants, and its creation event atomically.
     *
     * @param array<string, mixed> $asset
     * @param array<string, array<string, mixed>> $variants
     */
    public function createAsset(array $asset, array $variants): void
    {
        if ($this->pdo->inTransaction()) {
            throw new RuntimeException('MediaRepository requires control of its own database transaction.');
        }

        $this->pdo->beginTransaction();

        try {
            $assetSql = <<<'SQL'
                INSERT INTO media_assets (
                    media_id, status, original_name, storage_key, mime_type,
                    file_extension, file_size, width, height, checksum_sha256
                ) VALUES (
                    :media_id, 'active', :original_name, :storage_key, :mime_type,
                    :file_extension, :file_size, :width, :height, :checksum_sha256
                )
                SQL;
            $assetStatement = $this->pdo->prepare($assetSql);
            $assetStatement->execute([
                'media_id' => $asset['media_id'],
                'original_name' => $asset['original_name'],
                'storage_key' => $asset['storage_key'],
                'mime_type' => $asset['mime_type'],
                'file_extension' => $asset['file_extension'],
                'file_size' => $asset['file_size'],
                'width' => $asset['width'],
                'height' => $asset['height'],
                'checksum_sha256' => $asset['checksum_sha256'],
            ]);

            $variantSql = <<<'SQL'
                INSERT INTO media_variants (
                    media_id, variant_name, storage_key, mime_type,
                    file_size, width, height
                ) VALUES (
                    :media_id, :variant_name, :storage_key, :mime_type,
                    :file_size, :width, :height
                )
                SQL;
            $variantStatement = $this->pdo->prepare($variantSql);

            foreach ($variants as $name => $variant) {
                $variantStatement->execute([
                    'media_id' => $asset['media_id'],
                    'variant_name' => $name,
                    'storage_key' => $variant['storage_key'],
                    'mime_type' => $variant['mime_type'],
                    'file_size' => $variant['file_size'],
                    'width' => $variant['width'],
                    'height' => $variant['height'],
                ]);
            }

            $this->insertEvent(
                $asset['media_id'],
                'uploaded',
                'Image uploaded, processed and registered.',
                [
                    'mime_type' => $asset['mime_type'],
                    'file_size' => $asset['file_size'],
                    'variant_count' => count($variants),
                ]
            );

            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    /** @return array<string, mixed>|null */
    public function findActiveAsset(string $mediaId): ?array
    {
        $asset = $this->findAssetById($mediaId);
        return is_array($asset) && $asset['status'] === 'active' ? $asset : null;
    }

    /** @return array<string, mixed>|null */
    public function findAssetById(string $mediaId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT * FROM media_assets WHERE media_id = :media_id LIMIT 1'
        );
        $statement->execute(['media_id' => $mediaId]);
        $asset = $statement->fetch();

        if (!is_array($asset)) {
            return null;
        }

        $asset['variants'] = $this->findVariants($mediaId);
        return $asset;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listActiveAssets(int $limit = 50, int $offset = 0): array
    {
        $limit = max(1, min(100, $limit));
        $offset = max(0, $offset);

        $statement = $this->pdo->prepare(
            "SELECT * FROM media_assets
             WHERE status = 'active'
             ORDER BY created_at DESC
             LIMIT :limit OFFSET :offset"
        );
        $statement->bindValue('limit', $limit, PDO::PARAM_INT);
        $statement->bindValue('offset', $offset, PDO::PARAM_INT);
        $statement->execute();

        $assets = $statement->fetchAll();
        foreach ($assets as &$asset) {
            $asset['variants'] = $this->findVariants((string) $asset['media_id']);
        }
        unset($asset);

        return $assets;
    }

    /** @return list<array<string, mixed>> */
    public function findVariants(string $mediaId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT variant_name, storage_key, mime_type, file_size, width, height
             FROM media_variants WHERE media_id = :media_id ORDER BY variant_name'
        );
        $statement->execute(['media_id' => $mediaId]);
        return $statement->fetchAll();
    }

    public function setStatus(string $mediaId, string $status): void
    {
        if (!in_array($status, ['active', 'deleting', 'delete_failed'], true)) {
            throw new RuntimeException('Unsupported media status.');
        }

        $statement = $this->pdo->prepare(
            'UPDATE media_assets SET status = :status WHERE media_id = :media_id'
        );
        $statement->execute(['status' => $status, 'media_id' => $mediaId]);
    }

    public function deleteAssetRecord(string $mediaId): void
    {
        $statement = $this->pdo->prepare('DELETE FROM media_assets WHERE media_id = :media_id');
        $statement->execute(['media_id' => $mediaId]);
    }

    /**
     * Record a technical event. Context must contain safe metadata only.
     *
     * @param array<string, scalar|null> $context
     */
    public function recordEvent(
        ?string $mediaId,
        string $eventType,
        string $message,
        array $context = []
    ): void {
        $this->insertEvent($mediaId, $eventType, $message, $context);
    }

    /**
     * @param array<string, scalar|null> $context
     */
    private function insertEvent(
        ?string $mediaId,
        string $eventType,
        string $message,
        array $context
    ): void {
        $statement = $this->pdo->prepare(
            'INSERT INTO media_upload_logs (media_id, event_type, message, context_json)
             VALUES (:media_id, :event_type, :message, :context_json)'
        );
        $statement->execute([
            'media_id' => $mediaId,
            'event_type' => substr($eventType, 0, 50),
            'message' => substr($message, 0, 500),
            'context_json' => $context === []
                ? null
                : json_encode($context, JSON_THROW_ON_ERROR),
        ]);
    }
}
