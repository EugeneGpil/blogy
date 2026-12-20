<?php

declare(strict_types=1);

namespace Tests\Seo;

use App\Seo\ArticleSchema;
use App\Ship\View\JsonLd;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ArticleSchemaTest extends TestCase
{
    #[Test]
    public function it_is_a_json_ld_source(): void
    {
        $this->assertInstanceOf(JsonLd::class, $this->schema());
    }

    #[Test]
    public function it_lists_the_keys_in_schema_org_order_with_date_and_image(): void
    {
        $data = $this->schema(
            imageUrl: 'http://blogy.lc/uploads/a.jpg',
            publishedAt: new DateTimeImmutable('2024-05-06 07:08:09+00:00'),
        )->getJsonLdData();

        $this->assertSame(
            ['@context', '@type', 'headline', 'description', 'mainEntityOfPage', 'datePublished', 'image'],
            array_keys($data),
        );
        $this->assertSame('https://schema.org', $data['@context']);
        $this->assertSame('Article', $data['@type']);
        $this->assertSame('Head', $data['headline']);
        $this->assertSame('Desc', $data['description']);
        $this->assertSame('http://blogy.lc/article/a', $data['mainEntityOfPage']);
        $this->assertSame('2024-05-06T07:08:09+00:00', $data['datePublished']);
        $this->assertSame('http://blogy.lc/uploads/a.jpg', $data['image']);
    }

    #[Test]
    public function it_leaves_out_the_date_when_the_article_has_none(): void
    {
        $data = $this->schema(imageUrl: 'http://blogy.lc/uploads/a.jpg')->getJsonLdData();

        $this->assertArrayNotHasKey('datePublished', $data);
        $this->assertArrayHasKey('image', $data);
    }

    #[Test]
    public function it_leaves_out_the_image_when_the_article_has_none(): void
    {
        $data = $this->schema(publishedAt: new DateTimeImmutable('2024-05-06 07:08:09+00:00'))->getJsonLdData();

        $this->assertArrayNotHasKey('image', $data);
        $this->assertArrayHasKey('datePublished', $data);
    }

    #[Test]
    public function it_has_only_the_five_base_keys_without_date_and_image(): void
    {
        $this->assertSame(
            ['@context', '@type', 'headline', 'description', 'mainEntityOfPage'],
            array_keys($this->schema()->getJsonLdData()),
        );
    }

    private function schema(?string $imageUrl = null, ?DateTimeImmutable $publishedAt = null): ArticleSchema
    {
        return new ArticleSchema(
            headline: 'Head',
            description: 'Desc',
            url: 'http://blogy.lc/article/a',
            imageUrl: $imageUrl,
            publishedAt: $publishedAt,
        );
    }
}
