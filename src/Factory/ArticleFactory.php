<?php

declare(strict_types=1);

namespace App\Factory;

use App\Models\ArticleCard;
use App\Models\ArticleDetail;
use App\Models\ArticleImages;
use App\Models\ImageFile;
use DateTimeImmutable;

final class ArticleFactory
{
    /**
     * @param array<string, mixed> $row
     */
    public function createCard(array $row): ArticleCard
    {
        return new ArticleCard(
            id: (int)$row['id'],
            slug: (string)$row['slug'],
            title: (string)$row['title'],
            announce: (string)$row['announce'],
            publishedAt: new DateTimeImmutable($row['published_at']),
            images: $this->createImages($row),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    public function createDetail(array $row): ArticleDetail
    {
        return new ArticleDetail(
            id: (int)$row['id'],
            slug: (string)$row['slug'],
            title: (string)$row['title'],
            announce: (string)$row['announce'],
            content: (string)$row['content'],
            views: (int)$row['views'],
            publishedAt: $row['published_at'] === null ? null : new DateTimeImmutable($row['published_at']),
            images: $this->createImages($row),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function createImages(array $row): ArticleImages
    {
        return new ArticleImages(
            desktopModern: $this->createImageFile($row['dm_path'], $row['dm_width'], $row['dm_height']),
            desktopFallback: $this->createImageFile($row['df_path'], $row['df_width'], $row['df_height']),
            mobileModern: $this->createImageFile($row['mm_path'], $row['mm_width'], $row['mm_height']),
            mobileFallback: $this->createImageFile($row['mf_path'], $row['mf_width'], $row['mf_height']),
        );
    }

    private function createImageFile(?string $path, ?int $width, ?int $height): ?ImageFile
    {
        if ($path !== null && ImageFile::isPublicUploadPath($path)) {
            return new ImageFile(path: $path, width: (int)$width, height: (int)$height);
        }

        return null;
    }
}
