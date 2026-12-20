<?php

declare(strict_types=1);

namespace Tests\Controller;

use App\Ship\Http\Request;
use App\Ship\Http\Response;
use App\Ship\Http\Router;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Ship\Database\DatabaseTestCase;

final class HomeControllerTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateOk();
    }

    #[Test]
    public function it_answers_200_html_with_the_layout(): void
    {
        $response = $this->get();

        $this->assertSame(200, $response->status);
        $this->assertStringStartsWith('text/html', $response->headers['Content-Type']);
        $this->assertStringContainsString('<header', $response->body);
        $this->assertStringContainsString('<footer', $response->body);
    }

    #[Test]
    public function it_shows_no_articles_yet_for_an_empty_blog(): void
    {
        $response = $this->get();

        $this->assertSame(200, $response->status);
        $this->assertStringContainsString('No articles yet', $response->body);
    }

    #[Test]
    public function it_does_not_show_the_empty_message_when_articles_exist(): void
    {
        $this->seedOne('Title');

        $this->assertStringNotContainsString('No articles yet', $this->get()->body);
    }

    #[Test]
    public function it_shows_the_category_name_uppercased_with_a_view_all_link(): void
    {
        $category = $this->insertCategory('Web Dev', 'web-dev');
        $this->linkArticle($this->insertArticle(), $category, '2024-01-01 00:00:00');

        $body = $this->get()->body;

        $this->assertStringContainsString('WEB DEV', $body);
        $this->assertStringContainsString('View All', $body);
        $this->assertStringContainsString('href="/category/web-dev"', $body);
    }

    #[Test]
    public function it_links_the_category_title_to_its_category_page(): void
    {
        $category = $this->insertCategory('Web Dev', 'web-dev');
        $this->linkArticle($this->insertArticle(), $category, '2024-01-01 00:00:00');

        $body = $this->get()->body;

        // Matches the title link: <h2><a class="category-section__title-link" href="/category/web-dev">WEB DEV</a></h2> -> match
        $this->assertMatchesRegularExpression(
            '~<h2[^>]*>\s*<a class="category-section__title-link" href="/category/web-dev">\s*WEB DEV\s*</a>\s*</h2>~',
            $body,
        );
    }

    #[Test]
    public function it_links_the_card_to_its_article(): void
    {
        [$id] = $this->seedOne('Hello');

        $body = $this->get()->body;

        $this->assertStringContainsString("href=\"/article/article-$id\"", $body);
        $this->assertStringContainsString('Continue Reading', $body);
        $this->assertStringContainsString('Hello', $body);
        $this->assertStringContainsString('Announce', $body);
    }

    #[Test]
    public function it_escapes_the_article_title(): void
    {
        $this->seedOne('A <b>bold</b>');

        $body = $this->get()->body;

        $this->assertStringContainsString('A &lt;b&gt;bold&lt;/b&gt;', $body);
        $this->assertStringNotContainsString('<b>bold</b>', $body);
    }

    #[Test]
    public function it_renders_the_date_as_a_time_element(): void
    {
        $this->seedOne('Dated', '2019-07-19 10:00:00');

        $body = $this->get()->body;

        $this->assertStringContainsString('<time', $body);
        $this->assertStringContainsString('datetime="2019-07-19"', $body);
        $this->assertStringContainsString('July 19, 2019', $body);
    }

    #[Test]
    public function it_renders_a_picture_with_webp_source_lazy_loading_and_sizes(): void
    {
        [$id] = $this->seedOne('Pic');
        $this->insertArticleImage($id, 'mobile.modern', '/uploads/m.webp', 600, 375);
        $this->insertArticleImage($id, 'mobile.fallback', '/uploads/m.jpg', 600, 375);
        $this->insertArticleImage($id, 'desktop.modern', '/uploads/d.webp', 1200, 750);
        $this->insertArticleImage($id, 'desktop.fallback', '/uploads/d.jpg', 1200, 750);

        $body = $this->get()->body;

        $this->assertStringContainsString('<picture', $body);
        $this->assertStringContainsString('type="image/webp"', $body);
        $this->assertStringContainsString('/uploads/m.webp', $body);
        $this->assertStringContainsString('/uploads/d.webp', $body);
        $this->assertStringContainsString('media="(min-width: 992px)"', $body);
        $this->assertStringContainsString('loading="lazy"', $body);
        $this->assertStringContainsString('alt="Pic"', $body);
        // Matches an image with a width attribute: <img src="a.jpg" width="600"> -> match
        $this->assertMatchesRegularExpression('/<img[^>]*width="\d+"/', $body);
        // Matches an image with a height attribute: <img src="a.jpg" height="375"> -> match
        $this->assertMatchesRegularExpression('/<img[^>]*height="\d+"/', $body);
    }

    #[Test]
    public function it_escapes_the_image_alt_text(): void
    {
        [$id] = $this->seedOne('Say "hi" <i>');
        $this->insertArticleImage($id, 'mobile.fallback', '/uploads/m.jpg', 600, 375);

        $body = $this->get()->body;

        $this->assertStringNotContainsString('<i>', $body);
        $this->assertStringContainsString('alt="Say &quot;hi&quot; &lt;i&gt;"', $body);
    }

    #[Test]
    public function it_escapes_a_script_title_in_the_image_alt(): void
    {
        [$id] = $this->seedOne('a <script> title');
        $this->insertArticleImage($id, 'mobile.fallback', '/uploads/m.jpg', 600, 375);

        $body = $this->get()->body;

        $this->assertStringNotContainsString('<script>', $body);
        $this->assertStringContainsString('alt="a &lt;script&gt; title"', $body);
    }

    #[Test]
    public function it_renders_the_placeholder_for_a_card_without_images(): void
    {
        [$id] = $this->seedOne('Bare');

        $body = $this->get()->body;

        $this->assertPlaceholderCard($body, $id, 'Bare');
        $this->assertStringNotContainsString('<source', $body);
    }

    #[Test]
    public function it_renders_no_inline_styles(): void
    {
        $this->seedOne('Plain');

        $this->assertStringNotContainsString('style=', $this->get()->body);
    }

    #[Test]
    public function it_serves_head_like_get(): void
    {
        $this->seedOne('Head');

        $response = $this->container()->get(Router::class)->dispatch(new Request([], 'HEAD', '/'));

        $this->assertSame(200, $response->status);
        $this->assertStringContainsString('Head', $response->body);
    }

    #[Test]
    public function it_escapes_and_uppercases_a_category_name_with_html_and_multibyte_letters(): void
    {
        $category = $this->insertCategory("Caf\u{e9} <u> & co");
        $this->linkArticle($this->insertArticle(), $category, '2024-01-01 00:00:00');

        $body = $this->get()->body;

        $this->assertStringContainsString("CAF\u{c9} &lt;U&gt; &amp; CO", $body);
        $this->assertStringNotContainsString('<U>', $body);
        $this->assertStringNotContainsString('<u>', $body);
    }

    #[Test]
    public function it_uses_the_desktop_fallback_as_the_img_when_the_mobile_one_is_missing(): void
    {
        [$id] = $this->seedOne('Desk');
        $this->insertArticleImage($id, 'desktop.fallback', '/uploads/d.jpg', 1200, 750);

        $body = $this->get()->body;

        // Matches the desktop image with its size: <img src="/uploads/d.jpg" width="1200" height="750"> -> match
        $this->assertMatchesRegularExpression('/<img[^>]*src="\/uploads\/d\.jpg"[^>]*width="1200"[^>]*height="750"/', $body);
    }

    #[Test]
    public function it_renders_the_placeholder_when_both_fallbacks_are_missing(): void
    {
        [$id] = $this->seedOne('Modern only');
        $this->insertArticleImage($id, 'mobile.modern', '/uploads/m.webp', 600, 375);
        $this->insertArticleImage($id, 'desktop.modern', '/uploads/d.webp', 1200, 750);

        $this->assertPlaceholderCard($this->get()->body, $id, 'Modern only');
    }

    #[Test]
    public function it_uses_the_mobile_fallback_as_the_img_with_its_size(): void
    {
        [$id] = $this->seedOne('Mob');
        $this->insertArticleImage($id, 'mobile.fallback', '/uploads/m.jpg', 600, 375);
        $this->insertArticleImage($id, 'desktop.fallback', '/uploads/d.jpg', 1200, 750);

        $body = $this->get()->body;

        // Matches the mobile image with its size: <img src="/uploads/m.jpg" width="600" height="375"> -> match
        $this->assertMatchesRegularExpression('/<img[^>]*src="\/uploads\/m\.jpg"[^>]*width="600"[^>]*height="375"/', $body);
        $this->assertStringNotContainsString('/images/placeholder.svg', $body);
    }

    #[Test]
    #[DataProvider('invalidPaths')]
    public function it_never_prints_an_invalid_path_and_shows_the_placeholder(string $path): void
    {
        [$id] = $this->seedOne('Evil');
        $this->insertArticleImage($id, 'mobile.fallback', $path, 600, 375);
        $this->insertArticleImage($id, 'desktop.modern', $path, 1200, 750);
        $this->insertArticleImage($id, 'mobile.modern', $path, 600, 375);
        $this->insertArticleImage($id, 'desktop.fallback', $path, 1200, 750);

        $body = $this->get()->body;

        $this->assertStringNotContainsString(htmlspecialchars($path), $body);
        $this->assertStringNotContainsString('evil.jpg', $body);
        $this->assertStringNotContainsString('%2e%2e', $body);
        $this->assertPlaceholderCard($body, $id, 'Evil');
    }

    #[Test]
    public function it_drops_only_the_invalid_variant_and_keeps_the_valid_ones(): void
    {
        [$id] = $this->seedOne('Mixed');
        $this->insertArticleImage($id, 'mobile.fallback', '/uploads/a.jpg, /evil.jpg 2x', 600, 375);
        $this->insertArticleImage($id, 'desktop.fallback', '/uploads/d.jpg', 1200, 750);
        $this->insertArticleImage($id, 'desktop.modern', '/uploads/d.webp', 1200, 750);

        $body = $this->get()->body;

        $this->assertStringNotContainsString('evil.jpg', $body);
        // Matches the desktop image source: <img src="/uploads/d.jpg"> -> match
        $this->assertMatchesRegularExpression('/<img[^>]*src="\/uploads\/d\.jpg"/', $body);
        $this->assertStringContainsString('/uploads/d.webp', $body);
        $this->assertStringContainsString('media="(min-width: 992px)"', $body);
    }

    #[Test]
    public function it_escapes_the_title_in_the_placeholder_alt(): void
    {
        $this->seedOne('Say "hi" <i>');

        $body = $this->get()->body;

        $this->assertStringNotContainsString('<i>', $body);
        $this->assertStringContainsString('alt="Say &quot;hi&quot; &lt;i&gt;"', $body);
        $this->assertStringContainsString('/images/placeholder.svg', $body);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidPaths(): array
    {
        return [
            'comma list' => ['/uploads/a.jpg, /evil.jpg 2x'],
            'encoded traversal' => ['/uploads/%2e%2e/images/placeholder.svg'],
            'dot dot segment' => ['/uploads/../etc/evil.jpg'],
            'absolute url' => ['https://evil.com/uploads/evil.jpg'],
        ];
    }

    #[Test]
    public function it_puts_the_desktop_sources_before_the_mobile_one_and_the_img_last(): void
    {
        [$id] = $this->seedOne('Order');
        $this->insertArticleImage($id, 'mobile.modern', '/uploads/m.webp', 600, 375);
        $this->insertArticleImage($id, 'mobile.fallback', '/uploads/m.jpg', 600, 375);
        $this->insertArticleImage($id, 'desktop.modern', '/uploads/d.webp', 1200, 750);

        $body = $this->get()->body;

        $desktop = strpos($body, '/uploads/d.webp');
        $mobile = strpos($body, 'srcset="/uploads/m.webp"');
        $img = strpos($body, '<img');
        $this->assertNotFalse($desktop);
        $this->assertNotFalse($mobile);
        $this->assertLessThan($mobile, $desktop);
        $this->assertLessThan($img, $mobile);
    }

    #[Test]
    public function it_renders_at_most_four_cards_per_category_and_all_categories(): void
    {
        $first = $this->insertCategory('First');
        $second = $this->insertCategory('Second');
        foreach ([1, 2, 3, 4, 5] as $n) {
            $this->linkArticle($this->insertArticle("first-$n"), $first, '2024-01-0' . $n . ' 00:00:00');
            $this->linkArticle($this->insertArticle("second-$n"), $second, '2024-01-0' . $n . ' 00:00:00');
        }

        $body = $this->get()->body;

        $this->assertSame(8, substr_count($body, 'class="article-card '));
        $this->assertStringNotContainsString('first-1', $body);
        $this->assertStringNotContainsString('second-1', $body);
        $this->assertStringContainsString('first-2', $body);
        $this->assertStringContainsString('second-2', $body);
        $this->assertStringContainsString('first-5', $body);
        $this->assertStringContainsString('second-5', $body);
    }

    #[Test]
    public function it_marks_only_the_fourth_card_of_each_section_as_spare(): void
    {
        $first = $this->insertCategory('First');
        $second = $this->insertCategory('Second');
        foreach ([1, 2, 3, 4, 5] as $n) {
            $this->linkArticle($this->insertArticle("first-$n"), $first, '2024-01-0' . $n . ' 00:00:00');
            $this->linkArticle($this->insertArticle("second-$n"), $second, '2024-01-0' . $n . ' 00:00:00');
        }

        $body = $this->get()->body;

        $this->assertSame(2, substr_count($body, 'article-grid__item--spare'));
        $this->assertSame(8, substr_count($body, 'class="article-card '));
    }

    private function assertPlaceholderCard(string $body, int $articleId, string $title): void
    {
        $this->assertStringContainsString("<a class=\"article-card__image-link\" href=\"/article/article-$articleId\"", $body);
        // Matches the placeholder image with its size: <img src="/images/placeholder.svg" width="1200" height="750"> -> match
        $this->assertMatchesRegularExpression(
            '/<img[^>]*src="\/images\/placeholder\.svg"[^>]*width="1200"[^>]*height="750"/',
            $body,
        );
        // Matches a lazy-loaded image: <img loading="lazy"> -> match
        $this->assertMatchesRegularExpression('/<img[^>]*loading="lazy"/', $body);
        $this->assertStringContainsString('alt="' . htmlspecialchars($title) . '"', $body);
    }

    private function get(): Response
    {
        return $this->container()->get(Router::class)->dispatch(new Request([], 'GET', '/'));
    }

    /**
     * @return array{0: int, 1: int} article id, category id
     */
    private function seedOne(string $title, string $publishedAt = '2024-01-01 00:00:00'): array
    {
        $category = $this->insertCategory('PHP');
        $article = $this->insertArticle($title);
        $this->linkArticle($article, $category, $publishedAt);

        return [$article, $category];
    }
}
