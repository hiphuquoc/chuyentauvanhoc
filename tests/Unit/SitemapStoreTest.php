<?php

namespace Tests\Unit;

use App\Services\Sitemap\SitemapPublisher;
use App\Services\Sitemap\SitemapStore;
use App\Services\Sitemap\SitemapXml;
use PHPUnit\Framework\TestCase;

class SitemapStoreTest extends TestCase
{
    public function test_escape_keeps_ampersand_valid()
    {
        $xml = SitemapXml::urlset([
            ['loc' => 'https://example.com/a&b'],
        ]);

        $this->assertStringContainsString('https://example.com/a&amp;b', $xml);
        $this->assertNotFalse(simplexml_load_string($xml));
    }

    public function test_escape_drops_xml_control_characters()
    {
        $xml = SitemapXml::urlset([
            ['loc' => "https://example.com/a\x1cb", 'title' => "Cong ty\x1c mau", 'image' => 'https://example.com/a.jpg'],
        ], true);

        $this->assertStringNotContainsString("\x1c", $xml);
        $this->assertStringContainsString('https://example.com/ab', $xml);
        $this->assertNotFalse(simplexml_load_string($xml));
    }

    public function test_failed_publish_keeps_previous_sitemap()
    {
        $root = sys_get_temp_dir().'/sitemap-store-'.bin2hex(random_bytes(4));
        $store = new SitemapStore($root, 2);
        $publisher = new SitemapPublisher($store, 'https://example.com');

        $publisher->publishGroups([
            'pages_vi' => [
                ['loc' => 'https://example.com/'],
                ['loc' => 'https://example.com/a'],
                ['loc' => 'https://example.com/b'],
            ],
        ]);

        $before = $store->readLive('sitemap.xml');
        $this->assertStringContainsString('sitemap/pages_vi_1.xml', $before);
        $this->assertStringContainsString('sitemap/pages_vi_2.xml', $before);
        $this->assertFileDoesNotExist($root.'/sitemap/pages_vi.part1.xml');

        try {
            $publisher->publishGroups([
                'pages_vi' => [],
            ]);
            $this->fail('Lượt rỗng phải bị từ chối.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Không có URL', $e->getMessage());
        }

        $this->assertSame($before, $store->readLive('sitemap.xml'));
        $this->assertNotNull($store->readLive('sitemap/pages_vi_1.xml'));
    }

    public function test_single_group_stays_one_urlset()
    {
        $root = sys_get_temp_dir().'/sitemap-store-'.bin2hex(random_bytes(4));
        $store = new SitemapStore($root, 10);
        $publisher = new SitemapPublisher($store, 'https://example.com');
        $publisher->publishGroups([
            'pages' => [
                ['loc' => 'https://example.com/'],
            ],
        ]);

        $xml = $store->readLive('sitemap.xml');
        $this->assertStringContainsString('<urlset', $xml);
        $this->assertStringNotContainsString('<sitemapindex', $xml);
    }
}
