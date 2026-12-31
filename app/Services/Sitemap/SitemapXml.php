<?php

namespace App\Services\Sitemap;

/**
 * Bộ ghi XML sitemap theo giao thức Google.
 * Mọi giá trị động đều được escape, kể cả dấu & trong slug.
 */
class SitemapXml
{
    public static function escape($value)
    {
        return htmlspecialchars(self::xmlText($value), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /**
     * Bỏ ký tự XML 1.0 không hợp lệ. htmlspecialchars không loại các ký tự điều khiển này.
     */
    public static function xmlText($value)
    {
        $value = (string) $value;
        if ($value === '') {
            return '';
        }
        if (! mb_check_encoding($value, 'UTF-8')) {
            $converted = @iconv('UTF-8', 'UTF-8//IGNORE', $value);
            $value = is_string($converted) ? $converted : '';
        }
        $clean = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value);

        return is_string($clean) ? $clean : '';
    }

    public static function sitemapIndex(array $entries)
    {
        $lines = [
            '<?xml version="1.0" encoding="UTF-8"?>',
            '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">',
        ];

        foreach ($entries as $entry) {
            $loc = trim((string) ($entry['loc'] ?? ''));
            if ($loc === '') {
                continue;
            }
            $lines[] = '  <sitemap>';
            $lines[] = '    <loc>'.self::escape($loc).'</loc>';
            if (! empty($entry['lastmod'])) {
                $lines[] = '    <lastmod>'.self::escape($entry['lastmod']).'</lastmod>';
            }
            $lines[] = '  </sitemap>';
        }

        $lines[] = '</sitemapindex>';

        return implode("\n", $lines)."\n";
    }

    public static function urlsetOpen($withImage = false)
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"';
        if ($withImage) {
            $xml .= ' xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"';
        }
        $xml .= '>'."\n";

        return $xml;
    }

    public static function urlsetClose()
    {
        return '</urlset>'."\n";
    }

    public static function urlEntry(array $url)
    {
        $loc = trim((string) ($url['loc'] ?? ''));
        if ($loc === '') {
            return '';
        }

        $xml = "  <url>\n";
        $xml .= '    <loc>'.self::escape($loc)."</loc>\n";
        if (! empty($url['lastmod'])) {
            $xml .= '    <lastmod>'.self::escape($url['lastmod'])."</lastmod>\n";
        }

        $image = trim((string) ($url['image'] ?? ''));
        if ($image !== '') {
            $xml .= "    <image:image>\n";
            $xml .= '      <image:loc>'.self::escape($image)."</image:loc>\n";
            if (! empty($url['title'])) {
                $xml .= '      <image:title>'.self::escape($url['title'])."</image:title>\n";
            }
            $xml .= "    </image:image>\n";
        }

        $xml .= "  </url>\n";

        return $xml;
    }

    public static function urlset(array $urls, $withImage = false)
    {
        $xml = self::urlsetOpen($withImage);
        foreach ($urls as $url) {
            $xml .= self::urlEntry($url);
        }
        $xml .= self::urlsetClose();

        return $xml;
    }

    public static function lastmod($value)
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('c');
        }
        if (! is_string($value) || trim($value) === '') {
            return null;
        }
        $ts = strtotime($value);

        return $ts ? date('c', $ts) : null;
    }
}
