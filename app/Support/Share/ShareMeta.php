<?php

declare(strict_types=1);

namespace App\Support\Share;

final class ShareMeta
{
    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function build(array $input): array
    {
        $title = self::plain((string) ($input['title'] ?? ''));
        $description = self::plain((string) ($input['description'] ?? ''));
        $canonical = self::canonical((string) ($input['canonical'] ?? ''));
        $source = (string) ($input['image'] ?? '');
        $type = (string) ($input['type'] ?? 'website');
        if ($type === '' || $type === 'website') {
            $type = self::typeFromSeo((string) ($input['seo_type'] ?? ''));
        }
        if (! in_array($type, ['website', 'article', 'product', 'profile'], true)) {
            $type = 'website';
        }

        return [
            'title' => $title !== '' ? $title : self::siteName(),
            'description' => self::usableDescription($description, $title),
            'canonical' => $canonical,
            'canonical_tag' => (bool) ($input['canonical_tag'] ?? true),
            'image' => ShareCard::publicUrl($source),
            'type' => $type,
            'locale' => (string) ($input['locale'] ?? 'vi_VN'),
            'site_name' => self::siteName((string) ($input['site_name'] ?? '')),
            'published' => $type === 'article' ? (string) ($input['published'] ?? '') : '',
            'modified' => $type === 'article' ? (string) ($input['modified'] ?? '') : '',
            'twitter_creator' => self::plain((string) ($input['twitter_creator'] ?? '')),
        ];
    }

    public static function typeFromSeo(string $seoType): string
    {
        $kind = \App\Support\Schema\SchemaPage::kind($seoType);

        return match ($kind) {
            'article', 'blog' => 'article',
            'product', 'tour', 'hotel' => 'product',
            'profile' => 'profile',
            default => 'website',
        };
    }


    public static function siteName(string $given = ''): string
    {
        $given = self::plain($given);
        $schema = self::plain((string) config('schema.name', ''));
        $app = self::plain((string) config('app.name', ''));
        $host = strtolower((string) (parse_url((string) config('app.url'), PHP_URL_HOST) ?: ''));
        if ($given !== '' && ! self::isGenericSiteName($given, $app, $host)) {
            return $given;
        }
        if ($schema !== '' && ! self::isGenericSiteName($schema, $app, $host)) {
            return $schema;
        }

        return $given !== '' ? $given : ($schema !== '' ? $schema : $app);
    }


    private static function isGenericSiteName(string $value, string $app, string $host): bool
    {
        $bare = preg_replace('/^www\./', '', $host) ?: $host;

        return $value === $app || strcasecmp($value, $host) === 0 || strcasecmp($value, $bare) === 0;
    }

    public static function canonical(string $url): string
    {
        $canonical = ShareUrl::absolute($url) ?: ShareUrl::siteRoot();
        $canonical = self::stripDefaultLocale($canonical);
        $root = ShareUrl::siteRoot();
        if ($canonical === $root.'/') {
            return $root;
        }

        return $canonical;
    }


    public static function usableDescription(string $description, string $fallback = ''): string
    {
        $description = self::plain($description);
        if ($description !== '' && ! self::isPlaceholderDescription($description)) {
            return self::withSiteBrand($description);
        }
        $fallback = self::plain($fallback);
        if ($fallback !== '' && ! self::isPlaceholderDescription($fallback)) {
            return self::withSiteBrand($fallback);
        }
        $schema = self::plain((string) config('schema.description', ''));

        return self::withSiteBrand($schema !== '' ? $schema : $fallback);
    }

    private static function withSiteBrand(string $description): string
    {
        $brand = self::siteName();
        if ($description === '' || $brand === '') {
            return $description;
        }
        $hosts = [];
        foreach ([ShareUrl::siteRoot(), (string) config('app.url'), (string) config('share.public_origin')] as $origin) {
            $host = strtolower((string) (parse_url($origin, PHP_URL_HOST) ?: ''));
            $bare = preg_replace('/^www\./', '', $host) ?: $host;
            if ($bare !== '' && strcasecmp($brand, $bare) !== 0 && strcasecmp($brand, $host) !== 0) {
                $hosts[$bare] = true;
            }
        }
        foreach (array_keys($hosts) as $bare) {
            $pattern = '/(?<![a-z0-9.-])(?:www\.)?'.preg_quote($bare, '/').'(?![a-z0-9.-])/i';
            $description = preg_replace($pattern, $brand, $description) ?? $description;
        }

        return $description;
    }

    private static function isPlaceholderDescription(string $value): bool
    {
        $normalized = mb_strtolower(trim($value, " \t.!?"));

        return in_array($normalized, [
            'viết 1 đoạn giới thiệu về bạn',
            'write a short introduction about yourself',
        ], true) || str_contains($normalized, 'lorem ipsum');
    }

    public static function plain(string $value): string
    {
        $value = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $value) ?? '');
    }

    private static function stripDefaultLocale(string $url): string
    {
        $root = ShareUrl::siteRoot();
        if ($url === $root.'/vi' || $url === $root.'/vi/') {
            return $root;
        }

        return $url;
    }
}
