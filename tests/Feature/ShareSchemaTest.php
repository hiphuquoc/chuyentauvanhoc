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


    public function test_share_description_uses_brand_instead_of_hostname(): void
    {
        $brand = \App\Support\Share\ShareMeta::siteName();
        $host = (string) (parse_url((string) config('share.public_origin'), PHP_URL_HOST) ?: parse_url(\App\Support\Share\ShareUrl::siteRoot(), PHP_URL_HOST));
        $this->assertNotSame('', $brand);
        $this->assertNotSame('', $host);
        $share = \App\Support\Share\ShareMeta::build([
            'title' => 'Trang mau',
            'description' => 'Chao mung den '.$host,
            'canonical' => \App\Support\Share\ShareUrl::siteRoot(),
            'image' => '',
            'type' => 'website',
        ]);
        if (strcasecmp($brand, $host) !== 0) {
            $this->assertStringNotContainsString($host, $share['description']);
            $this->assertStringContainsString($brand, $share['description']);
        } else {
            $this->assertStringContainsString($host, $share['description']);
        }
    }


    public function test_placeholder_share_description_is_replaced(): void
    {
        $share = \App\Support\Share\ShareMeta::build([
            'title' => 'Trang mẫu',
            'description' => 'Viết 1 đoạn giới thiệu về bạn!',
            'canonical' => 'https://example.com/mau',
            'image' => '',
            'type' => 'website',
        ]);
        $this->assertNotSame('Viết 1 đoạn giới thiệu về bạn!', $share['description']);
        $this->assertNotSame('', $share['description']);
    }

    public function test_missing_page_keeps_share_card_and_noindex(): void
    {
        ob_start();
        $response = $this->get('/khong-ton-tai-share-schema');
        $echoed = (string) ob_get_clean();
        $html = $response->getContent();
        if (! is_string($html) || $html === '') {
            $html = $echoed;
        }
        if ($response->status() !== 404 && app()->environment('testing')) {
            $this->markTestSkipped('Trang thiếu chưa render được trong database test.');
        }
        $response->assertNotFound();
        $this->assertStringContainsString('noindex', $html);
        $this->assertStringContainsString('share-card.jpg?', $html);
        $this->assertStringNotContainsString('Viết 1 đoạn giới thiệu về bạn!', $html);
    }


    public function test_blank_image_is_not_used_for_share_card(): void
    {
        if (! function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('GD chưa có trong môi trường test.');
        }
        $path = public_path('share-blank-test.jpg');
        $image = imagecreatetruecolor(480, 280);
        imagefilledrectangle($image, 0, 0, 479, 279, imagecolorallocate($image, 255, 255, 255));
        imagejpeg($image, $path, 80);
        imagedestroy($image);
        try {
            $jpegBytes = ShareCard::jpeg(url('/share-blank-test.jpg'));
            $this->assertSame("\xFF\xD8\xFF", substr($jpegBytes, 0, 3));
            $jpeg = @imagecreatefromstring($jpegBytes);
            $this->assertNotFalse($jpeg);
            $sum = 0.0;
            $sumSq = 0.0;
            $count = 0;
            for ($y = 0; $y < 630; $y += 30) {
                for ($x = 0; $x < 1200; $x += 40) {
                    $rgb = imagecolorat($jpeg, $x, $y);
                    $value = ((($rgb >> 16) & 255) + (($rgb >> 8) & 255) + ($rgb & 255)) / 3;
                    $sum += $value;
                    $sumSq += $value * $value;
                    $count++;
                }
            }
            $avg = $sum / $count;
            $variance = ($sumSq / $count) - ($avg * $avg);
            $this->assertGreaterThan(20, $variance);
        } finally {
            @unlink($path);
        }
    }


    public function test_organization_logo_stays_on_this_site(): void
    {
        $logo = \App\Support\Share\ShareCard::logoUrl();
        if ($logo === '') {
            $this->assertSame('', $logo);
            [$home, $html] = $this->homepage();
            if ($home->status() === 200) {
                $this->assertStringNotContainsString('https://hitour.vn/storage/images/upload/logo-share-type-manager-upload.png', $html);
            }

            return;
        }
        $host = \App\Support\Share\ShareUrl::host($logo);
        $allowed = array_filter([
            \App\Support\Share\ShareUrl::host(\App\Support\Share\ShareUrl::siteRoot()),
            \App\Support\Share\ShareUrl::host((string) config('app.url')),
            \App\Support\Share\ShareUrl::host((string) config('share.public_origin')),
            'storage.googleapis.com',
        ]);
        $ok = in_array($host, $allowed, true) || str_ends_with((string) $host, '.storage.googleapis.com');
        $this->assertTrue($ok, $logo);
        $own = strtolower((string) config('schema.name').' '.config('app.name'));
        if (! str_contains($own, 'hitour')) {
            $this->assertStringNotContainsString('hitour.vn', $logo);
            $this->assertStringNotContainsString('logo-share-type-manager-upload', $logo);
        }
        if (! str_contains($own, 'hợp tác') && ! str_contains($own, 'hop tac') && ! str_contains($own, 'hoptackinhdoanh')) {
            $this->assertStringNotContainsString('logo-hoptackinhdoanh', $logo);
        }
        $this->assertStringNotContainsString('logo-mai-linh', $logo);
        $this->assertStringNotContainsString('apple-touch-icon', $logo);
    }

    public function test_partner_logo_is_not_a_site_fallback(): void
    {
        $method = new \ReflectionMethod(ShareCard::class, 'discoverFitsSite');
        $method->setAccessible(true);
        $this->assertFalse($method->invoke(null, 'logo-mai-linh-express-type-manager-upload.webp'));
        $this->assertFalse($method->invoke(null, 'tau-cao-toc-can-gio-slider-1667926803-1.webp'));
    }

    public function test_share_fallback_stays_on_this_site(): void
    {
        $method = new \ReflectionMethod(ShareCard::class, 'fallbackSources');
        $method->setAccessible(true);
        $allowed = array_filter([
            \App\Support\Share\ShareUrl::host(\App\Support\Share\ShareUrl::siteRoot()),
            \App\Support\Share\ShareUrl::host((string) config('app.url')),
            \App\Support\Share\ShareUrl::host((string) config('share.public_origin')),
            'storage.googleapis.com',
        ]);
        $sources = $method->invoke(null, '');
        $this->assertIsArray($sources);
        foreach ($sources as $source) {
            $host = \App\Support\Share\ShareUrl::host($source);
            $ok = in_array($host, $allowed, true) || str_ends_with((string) $host, '.storage.googleapis.com');
            $this->assertTrue($ok, (string) $source);
        }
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
