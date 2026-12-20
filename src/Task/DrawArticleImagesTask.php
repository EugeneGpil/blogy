<?php

declare(strict_types=1);

namespace App\Task;

use App\Models\SeedArticle;
use App\Seed\ArticleImageDrawer;
use App\Seed\ArticleImageFiles;

final class DrawArticleImagesTask
{
    public function __construct(
        private readonly ArticleImageDrawer $drawer,
        private readonly ArticleImageFiles $files,
    ) {
    }

    /**
     * @param list<SeedArticle> $articles
     */
    public function run(array $articles): int
    {
        $writtenCount = 0;
        foreach ($articles as $article) {
            foreach ($article->images as $image) {
                $file = $this->files->resolveFile($image->path);
                $this->files->write($file, $this->drawer->draw($article, $image));
                $writtenCount++;
            }
        }

        return $writtenCount;
    }
}
