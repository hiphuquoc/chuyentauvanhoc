<?php

declare(strict_types=1);

namespace App\Support\Share;

final class ShareMeta
{
    /**
     * @param  array<string, mixed>  $input
     * @return array<string, string>
     */
    public static function build(array $input): array
    {
        $title = self::plain((string) ($input['title'] ?? ''));
        $description = self::plain((string) ($input['description'] ?? ''));
        $canonical = ShareUrl::absolute((string) ($input['canonical'] ?? '')) ?: ShareUrl::siteRoot();
        $canonical = self::stripDefaultLocale($canonical);
        $source = (string) ($input['image'] ?? '');
        $type = (string) ($input['type'] ?? 'website');
        if ($type === '' || $type === 'website') {
            $type = self::typeFromSeo((string) ($input['seo_type'] ?? ''));
        }
        if (! in_array($type, ['website', 'article', 'product', 'profile'], true)) {
            $type = 'website';
        }

        return [
            'title' => $title !== '' ? $title : (string) config('app.name'),
            'description' => $description,
            'canonical' => $canonical,
            'image' => ShareCard::publicUrl($source),
            'type' => $type,
            'locale' => (string) ($input['locale'] ?? 'vi_VN'),
            'site_name' => self::plain((string) ($input['site_name'] ?? config('app.name'))),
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
            default => 'website',
        };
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
