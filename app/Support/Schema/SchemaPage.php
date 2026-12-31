<?php

declare(strict_types=1);

namespace App\Support\Schema;

use App\Support\Share\ShareMeta;
use App\Support\Share\ShareUrl;

/**
 * Đọc biến view hiện có của từng dự án rồi dựng một graph JSON-LD.
 */
final class SchemaPage
{
    /**
     * @param  array<string, mixed>  $vars
     */
    public static function script(string $part, array $vars): string
    {
        if ($part === 'organization') {
            return JsonLd::script(JsonLd::graph([
                SchemaGraph::organization(),
                SchemaGraph::website((string) ($vars['language'] ?? config('schema.language', 'vi'))),
            ]));
        }
        if ($part === 'breadcrumb') {
            $page = self::context($vars);
            $crumbs = self::crumbs($vars['breadcrumb'] ?? $vars['data'] ?? []);
            if ($crumbs === []) {
                return '';
            }

            return JsonLd::script(array_merge(
                ['@context' => 'https://schema.org'],
                SchemaGraph::breadcrumb($page['url'], $crumbs)
            ));
        }
        if ($part === 'faq') {
            $faqs = $vars['data'] ?? $vars['faqs'] ?? ($vars['itemSeo']->faqs ?? null);
            $page = self::context($vars);
            $page['kind'] = 'website';
            $page['faqs'] = $faqs;
            $graph = SchemaGraph::page($page);
            $faq = null;
            foreach ($graph['@graph'] as $node) {
                if (($node['@type'] ?? '') === 'FAQPage') {
                    $faq = $node;
                }
            }

            return $faq ? JsonLd::script(array_merge(['@context' => 'https://schema.org'], $faq)) : '';
        }
        if ($part === 'itemlist') {
            $page = self::context($vars);
            $page['items'] = self::listItems($vars['data'] ?? $vars['items'] ?? [], (string) ($vars['language'] ?? 'vi'));

            return SchemaGraph::itemListScript($page);
        }
        if ($part === 'series') {
            return '';
        }

        $page = self::context($vars);
        $page['site_nodes'] = false;
        if ($part === 'article' && in_array($page['kind'], ['article', 'blog'], true)) {
            $page['kind'] = 'article';
        } elseif ($part === 'article' && in_array($page['kind'], ['product', 'tour', 'hotel'], true)) {
            $page['kind'] = 'website';
        } elseif ($part === 'article') {
            $page['kind'] = $page['kind'] === 'website' ? 'website' : $page['kind'];
        } elseif ($part === 'product') {
            if (! in_array($page['kind'], ['product', 'tour', 'hotel'], true)) {
                return '';
            }
            $page['kind'] = self::commerceKind($page['kind'], $vars);
            $page['price'] = self::realPrice($vars);
            $page['currency'] = (string) ($vars['priceCurrency'] ?? $vars['currency'] ?? 'VND');
        }

        return JsonLd::script(SchemaGraph::page($page));
    }

    /**
     * @param  array<string, mixed>  $vars
     * @return array<string, mixed>
     */
    public static function context(array $vars): array
    {
        $seo = $vars['itemSeo'] ?? null;
        $item = $vars['item'] ?? $vars['data'] ?? $vars['info'] ?? null;
        if ($seo === null && is_object($item)) {
            $seo = $item->seo ?? $item->pages ?? $item;
        }
        if (is_object($seo) && isset($seo->infoSeo)) {
            $seo = $seo->infoSeo;
        }

        $name = self::value($seo, ['seo_title', 'title', 'name'])
            ?: self::value($item, ['seo_title', 'title', 'name'])
            ?: (string) config('schema.name', config('app.name'));
        $description = self::value($seo, ['seo_description', 'description'])
            ?: self::value($item, ['seo_description', 'description']);
        $slug = self::value($seo, ['slug_full', 'seo_alias_full', 'link_canonical'])
            ?: self::value($item, ['slug_full', 'seo_alias_full']);
        $url = ShareMeta::canonical($slug !== '' ? ShareUrl::siteRoot().'/'.ltrim($slug, '/') : ShareUrl::siteRoot());
        if (! empty($vars['listingCanonical'])) {
            $url = ShareMeta::canonical((string) $vars['listingCanonical']);
        }
        $image = \App\Support\Share\ShareImage::from($seo, $item, $vars['files'] ?? null);
        $type = self::value($seo, ['type']) ?: self::value($item, ['type']);
        $kind = self::kind($type, $vars);

        return [
            'url' => $url,
            'name' => ShareMeta::plain($name),
            'description' => ShareMeta::plain($description),
            'image' => $image,
            'kind' => $kind,
            'language' => (string) ($vars['language'] ?? config('schema.language', 'vi')),
            'published' => self::date(self::value($seo, ['created_at']) ?: self::value($item, ['created_at', 'published_at'])),
            'modified' => self::date(self::value($seo, ['updated_at']) ?: self::value($item, ['updated_at'])),
            'tax_id' => self::value($item, ['tax_code', 'tax_id']) ?: null,
            'address' => self::value($item, ['address', 'tax_address']) ?: null,
            'start_date' => self::date(self::value($item, ['start_date', 'event_date', 'started_at'])),
            'end_date' => self::date(self::value($item, ['end_date', 'ended_at'])),
            'faqs' => is_object($seo) ? ($seo->faqs ?? null) : null,
            'sku' => self::value($item, ['sku', 'code']) ?: null,
        ];
    }

    /**
     * @param  array<string, mixed>  $vars
     */
    public static function kind(string $type, array $vars = []): string
    {
        $type = strtolower($type);
        $map = [];
        try {
            if (function_exists('app') && app()->bound('config')) {
                $map = (array) config('schema.kinds', []);
            }
        } catch (\Throwable) {
            $map = [];
        }
        if ($type !== '' && isset($map[$type])) {
            return (string) $map[$type];
        }
        if (! empty($vars['company'])) {
            return 'company';
        }
        if (str_contains($type, 'blog') && str_contains($type, 'category')) {
            return 'listing';
        }
        if (str_contains($type, 'blog') || str_contains($type, 'article') || str_contains($type, 'post')) {
            return 'article';
        }
        if (str_contains($type, 'tour')) {
            return str_contains($type, 'info') ? 'tour' : 'listing';
        }
        if (str_contains($type, 'hotel')) {
            return str_contains($type, 'info') ? 'hotel' : 'listing';
        }
        if (str_contains($type, 'product') || str_contains($type, 'wallpaper')) {
            return 'product';
        }
        if (str_contains($type, 'company')) {
            return str_contains($type, 'detail') || $type === 'company_info' ? 'company' : 'listing';
        }
        if (str_contains($type, 'event') || str_contains($type, 'contest') || str_contains($type, 'giai')) {
            return 'event';
        }
        if (str_contains($type, 'trainer') || str_contains($type, 'referee') || str_contains($type, 'athlete') || str_contains($type, 'teacher')) {
            return 'profile';
        }
        if (str_contains($type, 'guide') || str_contains($type, 'document')) {
            return 'article';
        }
        if (preg_match('/location|category|tag_|style_|continent|country|departure|industry|province|hub/', $type)) {
            return 'listing';
        }
        if (str_contains($type, 'partner')) {
            return 'company';
        }
        if (preg_match('/ship_info|air_info|service_info|combo_info/', $type)) {
            return 'product';
        }
        if ($type === '' || $type === 'home' || $type === 'page_info' || $type === 'page') {
            return 'website';
        }

        return 'website';
    }

    /**
     * @param  array<string, mixed>  $vars
     */
    private static function commerceKind(string $kind, array $vars): string
    {
        if (in_array($kind, ['tour', 'hotel', 'product'], true)) {
            return $kind;
        }
        $default = (string) config('schema.commerce_kind', 'product');

        return $default !== '' ? $default : 'product';
    }

    /**
     * @param  array<string, mixed>  $vars
     */
    private static function realPrice(array $vars): ?float
    {
        $item = $vars['item'] ?? $vars['data'] ?? null;
        if (is_object($item)) {
            foreach (['sale_price', 'price', 'regular_price', 'price_sell'] as $field) {
                $value = $item->{$field} ?? null;
                if (is_numeric($value) && (float) $value > 0) {
                    return (float) $value;
                }
            }
        }
        foreach (['price', 'lowPrice', 'gia'] as $key) {
            if (isset($vars[$key]) && is_numeric($vars[$key]) && (float) $vars[$key] > 0) {
                $high = $vars['highPrice'] ?? null;
                if ($key === 'lowPrice' && is_numeric($high) && (float) $high > 0 && (float) $high !== (float) $vars[$key]) {
                    return (float) $vars[$key];
                }
                if ($key !== 'lowPrice') {
                    return (float) $vars[$key];
                }
                if (! isset($vars['highPrice']) || (float) $vars['highPrice'] === (float) $vars[$key]) {
                    return (float) $vars[$key];
                }
            }
        }

        return null;
    }

    /** @param  list<string>  $keys */
    private static function value(mixed $row, array $keys): string
    {
        if (! is_object($row) && ! is_array($row)) {
            return '';
        }
        foreach ($keys as $key) {
            $value = is_array($row) ? ($row[$key] ?? null) : ($row->{$key} ?? null);
            if (is_scalar($value) && trim((string) $value) !== '') {
                return trim((string) $value);
            }
        }

        return '';
    }

    private static function date(string $value): ?string
    {
        if ($value === '') {
            return null;
        }
        $time = strtotime($value);

        return $time ? date('c', $time) : null;
    }

    /** @return list<array{name: string, url: string}> */
    private static function crumbs(mixed $breadcrumb): array
    {
        $crumbs = [[
            'name' => (string) config('schema.home_label', 'Trang chủ'),
            'url' => ShareUrl::siteRoot(),
        ]];
        if (! is_iterable($breadcrumb)) {
            return $crumbs;
        }
        foreach ($breadcrumb as $item) {
            $name = self::value($item, ['title', 'seo_title', 'name']);
            $slug = self::value($item, ['slug_full', 'url']);
            if ($name === '' || $slug === '') {
                continue;
            }
            $crumbs[] = [
                'name' => $name,
                'url' => ShareMeta::canonical(str_starts_with($slug, 'http') ? $slug : ShareUrl::siteRoot().'/'.ltrim($slug, '/')),
            ];
        }

        return $crumbs;
    }

    /** @return list<array{name: string, url: string}> */
    private static function listItems(mixed $data, string $language): array
    {
        $items = [];
        if (! is_iterable($data)) {
            return $items;
        }
        foreach ($data as $row) {
            $seo = is_object($row) ? ($row->seo ?? $row) : $row;
            if (is_object($row) && isset($row->seos)) {
                foreach ($row->seos as $rel) {
                    if (($rel->infoSeo->language ?? null) === $language) {
                        $seo = $rel->infoSeo;
                        break;
                    }
                }
            }
            $name = self::value($seo, ['title', 'seo_title', 'name']);
            $slug = self::value($seo, ['slug_full', 'url']);
            if ($name === '' || $slug === '') {
                continue;
            }
            $items[] = [
                'name' => $name,
                'url' => ShareMeta::canonical(str_starts_with($slug, 'http') ? $slug : ShareUrl::siteRoot().'/'.ltrim($slug, '/')),
            ];
        }

        return $items;
    }
}
