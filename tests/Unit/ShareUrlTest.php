<?php

namespace Tests\Unit;

use App\Support\Schema\JsonLd;
use App\Support\Schema\SchemaPage;
use App\Support\Share\ShareCard;
use App\Support\Share\ShareUrl;
use PHPUnit\Framework\TestCase;

class ShareUrlTest extends TestCase
{
    public function test_absolute_url_is_kept(): void
    {
        $this->assertSame(
            'https://cdn.example/a.webp',
            ShareUrl::absolute('https://cdn.example/a.webp', 'https://example.com')
        );
    }

    public function test_public_prefix_is_removed(): void
    {
        $this->assertSame(
            'https://example.com/storage/images/a.webp',
            ShareUrl::absolute('/public/storage/images/a.webp', 'https://example.com')
        );
    }

    public function test_filesystem_prefix_does_not_hide_the_real_url(): void
    {
        $this->assertSame(
            'https://storage.googleapis.com/bucket/a.webp',
            ShareUrl::absolute('/www/wwwroot/site/public/https://storage.googleapis.com/bucket/a.webp', 'https://example.com')
        );
    }

    public function test_relative_path_uses_the_site_root(): void
    {
        $this->assertSame(
            'https://example.com/images/a.jpg',
            ShareUrl::absolute('images/a.jpg', 'https://example.com')
        );
    }

    public function test_json_ld_escapes_script_breakout(): void
    {
        $json = JsonLd::encode(['name' => '</script><script>alert(1)']);
        $this->assertStringNotContainsString('</script>', $json);
        $this->assertNotNull(json_decode($json));
    }

    public function test_placeholder_and_site_root_are_weak_share_sources(): void
    {
        $this->assertTrue(ShareCard::isWeakSource('https://example.com/'));
        $this->assertTrue(ShareCard::isWeakSource('https://example.com/storage/images/image-default-660x660.webp'));
        $this->assertTrue(ShareCard::isWeakSource('https://example.com/images/svg/bg-wave-2.png'));
        $this->assertFalse(ShareCard::isWeakSource('https://example.com/storage/images/upload/banner.jpg'));
    }

    public function test_homepage_kind_is_website_and_blog_kind_is_article(): void
    {
        $this->assertSame('website', SchemaPage::kind('home'));
        $this->assertSame('article', SchemaPage::kind('blog_info'));
        $this->assertSame('company', SchemaPage::kind('company_info'));
        $this->assertSame('tour', SchemaPage::kind('tour_info'));
        $this->assertSame('hotel', SchemaPage::kind('hotel_info'));
        $this->assertSame('product', SchemaPage::kind('wallpaper_info'));
        $this->assertSame('profile', SchemaPage::kind('trainer_info'));
        $this->assertSame('tour', SchemaPage::kind('tour_info_foreign'));
        $this->assertSame('listing', SchemaPage::kind('tour_location'));
        $this->assertSame('product', SchemaPage::kind('ship_info'));
    }

    public function test_profile_share_type_and_logo_source(): void
    {
        $this->assertSame('profile', \App\Support\Share\ShareMeta::typeFromSeo('trainer_info'));
        $this->assertTrue(ShareCard::isLogoSource('https://example.com/storage/images/logo-site.webp'));
        $this->assertFalse(ShareCard::isLogoSource('https://example.com/storage/images/upload/banner.jpg'));
    }
}
