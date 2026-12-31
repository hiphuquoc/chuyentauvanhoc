<?php

namespace App\Services\Sitemap;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sitemap cho site đọc URL từ bảng seo, hoặc seo_translations khi site đa ngôn ngữ.
 * Bỏ loại rỗng. Không ghi URL sitemap vào urlset.
 */
class SeoSitemapGenerator
{
    /** @var bool */
    private $defaultLocaleOnly;

    public function __construct($defaultLocaleOnly = false)
    {
        $this->defaultLocaleOnly = (bool) $defaultLocaleOnly;
    }

    public function generate()
    {
        $store = new SitemapStore(
            storage_path('app/sitemaps'),
            (int) config('sitemap.max_urls', 10000)
        );
        $publisher = new SitemapPublisher($store, $this->baseUrl(), false);

        return $publisher->publishGroups($this->groups());
    }

    public function groups()
    {
        if (Schema::hasTable('seo_translations') && Schema::hasTable('languages')) {
            return $this->translationGroups();
        }

        return $this->seoGroups();
    }

    private function seoGroups()
    {
        if (! Schema::hasTable('seo')) {
            return ['pages' => $this->staticPages()];
        }

        $slugColumn = $this->slugColumn();
        $types = DB::table('seo')
            ->whereNotNull('type')
            ->where('type', '!=', '')
            ->whereNotNull($slugColumn)
            ->where($slugColumn, '!=', '')
            ->distinct()
            ->orderBy('type')
            ->pluck('type');

        $groups = [];
        $static = $this->staticPages();
        if ($static !== []) {
            $groups['pages'] = $static;
        }
        foreach ($types as $type) {
            $groups[(string) $type] = $this->seoUrls((string) $type);
        }

        return $groups;
    }

    private function seoUrls($type)
    {
        $base = $this->baseUrl();
        $slugColumn = $this->slugColumn();
        $lastId = 0;
        while (true) {
            $rows = DB::table('seo')
                ->where('type', $type)
                ->where('id', '>', $lastId)
                ->whereNotNull($slugColumn)
                ->where($slugColumn, '!=', '')
                ->orderBy('id')
                ->limit(500)
                ->get(['id', $slugColumn, 'updated_at']);
            if ($rows->isEmpty()) {
                break;
            }
            $live = $this->liveSeoIds((string) $type, $rows->pluck('id')->all());
            foreach ($rows as $row) {
                $lastId = (int) $row->id;
                if (is_array($live) && ! isset($live[(int) $row->id])) {
                    continue;
                }
                $slug = ltrim((string) $row->{$slugColumn}, '/');
                if ($slug === '' || substr($slug, -4) === '.xml') {
                    continue;
                }
                yield [
                    'loc' => $base.'/'.$slug,
                    'lastmod' => SitemapXml::lastmod($row->updated_at),
                ];
            }
        }
    }

    private function translationGroups()
    {
        $default = $this->defaultLanguage();
        $languages = DB::table('languages')->orderBy('id')->get();
        $groups = [];
        $static = $this->staticPages();
        if ($static !== []) {
            $groups['pages'] = $static;
        }

        foreach ($languages as $language) {
            $code = strtolower((string) ($language->code ?? ''));
            $isDefault = ! empty($language->is_default) || ($default && (int) $language->id === (int) $default->id);
            if ($this->defaultLocaleOnly && ! $isDefault) {
                continue;
            }
            if ($code === '') {
                continue;
            }
            $types = DB::table('seo_translations as t')
                ->join('seo as s', 's.id', '=', 't.seo_id')
                ->where('t.language_id', $language->id)
                ->where('t.status', 'published')
                ->whereNotNull('t.slug_full')
                ->where('t.slug_full', '!=', '')
                ->whereNotNull('s.type')
                ->distinct()
                ->orderBy('s.type')
                ->pluck('s.type');
            foreach ($types as $type) {
                $groups[$type.'_'.$code] = $this->translationUrls((int) $language->id, (string) $type, $code, $isDefault);
            }
        }

        return $groups;
    }

    private function translationUrls($languageId, $type, $code, $isDefault)
    {
        $base = $this->baseUrl();
        $lastId = 0;
        while (true) {
            $rows = DB::table('seo_translations as t')
                ->join('seo as s', 's.id', '=', 't.seo_id')
                ->where('t.language_id', $languageId)
                ->where('s.type', $type)
                ->where('t.status', 'published')
                ->where('t.id', '>', $lastId)
                ->whereNotNull('t.slug_full')
                ->where('t.slug_full', '!=', '')
                ->orderBy('t.id')
                ->limit(500)
                ->get(['t.id', 't.seo_id', 't.slug_full', 't.updated_at']);
            if ($rows->isEmpty()) {
                break;
            }
            $live = $this->liveSeoIds((string) $type, $rows->pluck('seo_id')->all());
            foreach ($rows as $row) {
                $lastId = (int) $row->id;
                if (is_array($live) && ! isset($live[(int) $row->seo_id])) {
                    continue;
                }
                $slug = ltrim((string) $row->slug_full, '/');
                if ($slug === '') {
                    continue;
                }
                $prefix = $isDefault ? '' : '/'.$code;
                yield [
                    'loc' => $base.$prefix.'/'.$slug,
                    'lastmod' => SitemapXml::lastmod($row->updated_at),
                ];
            }
        }
    }

    private function staticPages()
    {
        $paths = config('sitemap.static_paths', ['/']);
        if (! is_array($paths) || $paths === []) {
            return [];
        }
        $base = $this->baseUrl();
        $urls = [];
        foreach ($paths as $path) {
            $path = '/'.ltrim((string) $path, '/');
            if ($path === '/') {
                $urls[] = ['loc' => $base.'/'];
            } else {
                $urls[] = ['loc' => $base.$path];
            }
        }

        return $urls;
    }


    private function liveSeoIds($type, $seoIds)
    {
        $seoIds = array_values(array_filter(array_map('intval', $seoIds)));
        if ($seoIds === [] || ! Schema::hasTable($type) || ! Schema::hasColumn($type, 'seo_id')) {
            return null;
        }

        return array_fill_keys(
            DB::table($type)->whereIn('seo_id', $seoIds)->pluck('seo_id')->all(),
            true
        );
    }

    private function slugColumn()
    {
        if (Schema::hasColumn('seo', 'slug_full')) {
            return 'slug_full';
        }
        if (Schema::hasColumn('seo', 'seo_alias_full')) {
            return 'seo_alias_full';
        }

        return 'slug_full';
    }

    private function defaultLanguage()
    {
        if (! Schema::hasTable('languages')) {
            return null;
        }

        return DB::table('languages')->where('is_default', 1)->first()
            ?: DB::table('languages')->orderBy('id')->first();
    }

    private function baseUrl()
    {
        return rtrim((string) config('app.url'), '/');
    }
}
