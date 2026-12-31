<?php

namespace App\Services\Sitemap;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sitemap cho site dùng config/tablemysql + bảng seo.
 * Chỉ đưa ngôn ngữ và loại thực sự có URL. company_info đọc theo khoảng id, không offset.
 */
class TableSitemapGenerator
{
    public function generate()
    {
        $store = new SitemapStore(
            storage_path('app/sitemaps'),
            (int) config('sitemap.max_urls', 10000)
        );
        $publisher = new SitemapPublisher($store, $this->baseUrl(), true);

        return $publisher->publishGroups($this->groups());
    }

    public function groups()
    {
        $groups = [];
        foreach ($this->languages() as $language) {
            foreach ((array) config('tablemysql', []) as $type => $cfg) {
                if (empty($cfg['sitemap'])) {
                    continue;
                }
                if (! $this->typeHasRows($type, $cfg, $language)) {
                    continue;
                }
                $groups[$type.'_'.$language] = $this->urlsFor($type, $cfg, $language);
            }
        }

        return $groups;
    }

    private function languages()
    {
        $codes = [];
        foreach ((array) config('language', []) as $key => $lang) {
            $code = is_array($lang) ? (string) ($lang['key'] ?? $key) : (string) $key;
            $code = strtolower(trim($code));
            if (preg_match('/^[a-z]{2}$/', $code)) {
                $codes[] = $code;
            }
        }

        return array_values(array_unique($codes));
    }

    private function typeHasRows($type, array $cfg, $language)
    {
        $relation = $cfg['seo_relation'] ?? '';
        $idCol = $type.'_id';
        if ($relation === '' || ! Schema::hasTable($relation) || ! Schema::hasTable('seo')) {
            return false;
        }

        return DB::table($relation.' as r')
            ->join('seo as s', 's.id', '=', 'r.seo_id')
            ->where('s.language', $language)
            ->whereNotNull('s.slug_full')
            ->where('s.slug_full', '!=', '')
            ->exists();
    }

    private function urlsFor($type, array $cfg, $language)
    {
        $relation = $cfg['seo_relation'];
        $table = $cfg['table'];
        $idCol = $type.'_id';
        $lastId = 0;
        $base = $this->baseUrl();

        while (true) {
            $rows = DB::table($relation.' as r')
                ->join('seo as s', 's.id', '=', 'r.seo_id')
                ->join($table.' as c', 'c.id', '=', 'r.'.$idCol)
                ->where('s.language', $language)
                ->where('c.id', '>', $lastId)
                ->whereNotNull('s.slug_full')
                ->where('s.slug_full', '!=', '')
                ->orderBy('c.id')
                ->limit(500)
                ->select(['c.id', 's.slug_full', 's.updated_at', 's.seo_title', 's.image'])
                ->get();

            if ($rows->isEmpty()) {
                break;
            }

            foreach ($rows as $row) {
                $lastId = (int) $row->id;
                $slug = ltrim((string) $row->slug_full, '/');
                if ($slug === '') {
                    continue;
                }
                $loc = ($type === 'page_info' && $slug === 'vi')
                    ? $base.'/'
                    : $base.'/'.$slug;
                $title = (string) ($row->seo_title ?? '');
                if (class_exists(\App\Helpers\BlogListing::class)) {
                    $title = \App\Helpers\BlogListing::publicTitle($title);
                }
                yield [
                    'loc' => $loc,
                    'lastmod' => SitemapXml::lastmod($row->updated_at),
                    'image' => $this->imageUrl($row->image ?? null),
                    'title' => $title,
                ];
            }
        }
    }

    private function imageUrl($image)
    {
        $image = trim((string) $image);
        if ($image !== '' && class_exists(\App\Helpers\Image::class)) {
            $image = (string) \App\Helpers\Image::getUrlImageLargeByUrlImage($image);
        }
        if ($image === '') {
            $fallback = config('image.default');
            $image = is_string($fallback) ? $fallback : '';
        }
        if ($image === '') {
            return '';
        }
        if (preg_match('#^https?://#i', $image)) {
            return $image;
        }

        return $this->baseUrl().'/'.ltrim($image, '/');
    }

    private function baseUrl()
    {
        return rtrim((string) config('app.url'), '/');
    }
}
