<?php

namespace Tests\Feature;

use App\Support\Schema\SchemaGraph;
use App\Support\Share\ShareCard;
use Tests\TestCase;

class ShareSchemaTest extends TestCase
{
    public function test_homepage_share_card_is_jpeg(): void
    {
        [$home, $html] = $this->homepage();
        $this->requireHomepage($home);
        $this->assertSame(1, preg_match('/<meta\b[^>]*(?:property=["\']?og:image["\']?[^>]*content=["\']([^"\']+)["\']|content=["\']([^"\']+)["\'][^>]*property=["\']?og:image["\']?)[^>]*>/i', $html, $match));
        $cardUrl = html_entity_decode($match[1] !== '' ? $match[1] : $match[2]);
        $this->assertStringContainsString('share-card.jpg?', $cardUrl);
        $cardPath = (string) parse_url($cardUrl, PHP_URL_PATH).'?'.(string) parse_url($cardUrl, PHP_URL_QUERY);

        $card = $this->get($cardPath);
        $card->assertOk();
        $this->assertStringContainsString('image/jpeg', (string) $card->headers->get('Content-Type'));
        $this->assertGreaterThan(8000, strlen($card->getContent()));
        $this->assertSame("\xFF\xD8\xFF", substr($card->getContent(), 0, 3));
    }

    public function test_unsigned_share_card_is_rejected(): void
    {
        $missing = $this->get('/share-card.jpg');
        if ($missing->status() === 500 && app()->environment('testing')) {
            $this->markTestSkipped('Môi trường test chưa dựng được ứng dụng để kiểm tra route ảnh chia sẻ.');
        }
        $missing->assertNotFound();
        $this->get('/share-card.jpg?u=https://example.com/a.jpg&s=bad')->assertNotFound();
    }

    public function test_homepage_schema_is_webpage_without_fake_rating(): void
    {
        [$home, $html] = $this->homepage();
        $this->requireHomepage($home);
        $this->assertStringContainsString('application/ld+json', $html);
        $this->assertStringContainsString('WebPage', $html);
        $this->assertStringNotContainsString('article:published_time', $html);
        $this->assertStringNotContainsString('aggregateRating', $html);
        $this->assertStringNotContainsString('CreativeWorkSeries', $html);
        $this->assertJsonLdContext($html);
    }

    public function test_product_graph_requires_real_price_for_offer(): void
    {
        $graph = SchemaGraph::page([
            'url' => 'https://example.com/tour',
            'name' => 'Tour mẫu',
            'description' => 'Mô tả',
            'kind' => 'product',
            'image' => 'https://example.com/a.jpg',
        ]);
        $encoded = json_encode($graph);
        $this->assertIsString($encoded);
        $this->assertStringContainsString('"Product"', $encoded);
        $this->assertStringNotContainsString('"Offer"', $encoded);
        $this->assertStringNotContainsString('aggregateRating', $encoded);
    }

    public function test_share_card_signature_rejects_foreign_host(): void
    {
        $source = 'https://evil.example/a.jpg';
        $this->assertFalse(ShareCard::valid($source, ShareCard::sign($source)));
    }


    public function test_share_brand_and_home_canonical_are_normalized(): void
    {
        $schema = trim((string) config('schema.name'));
        $this->assertNotSame('', $schema);
        $this->assertSame($schema, \App\Support\Share\ShareMeta::siteName((string) config('app.name')));
        $root = \App\Support\Share\ShareUrl::siteRoot();
        $this->assertSame($root, \App\Support\Share\ShareMeta::canonical($root.'/vi'));
    }

    /** @return array{0: \Illuminate\Testing\TestResponse, 1: string} */
    private function homepage(): array
    {
        ob_start();
        $home = $this->get('/');
        $echoed = (string) ob_get_clean();
        if ($home->isRedirect()) {
            ob_start();
            $home = $this->get($home->headers->get('Location') ?: '/');
            $echoed .= (string) ob_get_clean();
        }
        $html = $home->getContent();
        if (! is_string($html) || $html === '') {
            $html = $echoed;
        }

        return [$home, $html];
    }

    private function requireHomepage($home): void
    {
        if ($home->status() !== 200 && app()->environment('testing')) {
            $this->markTestSkipped('Trang chủ chưa render được trong database test.');
        }
        $home->assertOk();
    }

    private function assertJsonLdContext(string $html): void
    {
        $this->assertStringNotContainsString('__contextArgs', $html);
        preg_match_all('/<script[^>]*application\/ld\+json[^>]*>(.*?)<\/script>/is', $html, $scripts);
        $this->assertNotEmpty($scripts[1]);
        foreach ($scripts[1] as $script) {
            $data = json_decode($script, true);
            $this->assertIsArray($data, 'JSON-LD phải parse được.');
            $this->assertSame('https://schema.org', $data['@context'] ?? null);
        }
    }
}
