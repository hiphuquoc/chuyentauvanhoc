<?php

namespace App\Http\Controllers;

use App\Services\Sitemap\SitemapStore;
use Illuminate\Http\Request;

class SitemapController extends Controller
{
    public static function serve($filePath)
    {
        $filePath = ltrim((string) $filePath, '/');
        $store = self::store();

        if ($filePath === 'sitemap.xml') {
            if (! $store->hasLiveIndex() && config('sitemap.generate_on_miss')) {
                self::generateOnMiss();
                $store = self::store();
            }

            return self::xmlOrMissing($store, 'sitemap.xml');
        }

        if (preg_match('#^sitemap/[a-z0-9_]+\\.xml$#', $filePath)) {
            $live = $store->readLive($filePath);
            if ($live !== null && $live !== '') {
                return self::xml($live);
            }
        }

        $legacy = self::legacyRelative($filePath);
        if ($legacy !== null) {
            $old = $store->readLive($legacy);
            if ($old !== null && $old !== '' && ! $store->hasLiveIndex()) {
                return self::xml($old);
            }
            if ($store->readLive($legacy) !== null && ! self::isNewLeaf($filePath)) {
                return self::xml($store->readLive($legacy));
            }
            if ($store->hasLiveIndex() && self::manifestIsFlat($store)) {
                return redirect('/sitemap.xml', 301);
            }
            if ($old !== null && $old !== '') {
                return self::xml($old);
            }
        }

        abort(404);
    }

    public static function legacy(Request $request, $language = null, $type = null)
    {
        $path = 'sitemap';
        if (is_string($language) && $language !== '') {
            $path .= '/'.$language;
        }
        if (is_string($type) && $type !== '') {
            $path .= '/'.$type;
        }

        return self::serve($path.'.xml');
    }

    private static function generateOnMiss()
    {
        $lockPath = storage_path('app/sitemaps/.generate.lock');
        if (! is_dir(dirname($lockPath))) {
            mkdir(dirname($lockPath), 0775, true);
        }
        $lock = fopen($lockPath, 'c');
        if ($lock === false || ! flock($lock, LOCK_EX | LOCK_NB)) {
            return;
        }
        try {
            if (self::usesRelationTables()) {
                (new \App\Services\Sitemap\TableSitemapGenerator())->generate();
            } else {
                (new \App\Services\Sitemap\SeoSitemapGenerator((bool) config('sitemap.default_locale_only', false)))->generate();
            }
        } catch (\Throwable $e) {
            report($e);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private static function usesRelationTables()
    {
        $config = config('tablemysql');
        if (! is_array($config) || $config === []) {
            return false;
        }
        foreach ($config as $row) {
            $relation = is_array($row) ? (string) ($row['seo_relation'] ?? '') : '';
            if ($relation !== '' && \Illuminate\Support\Facades\Schema::hasTable($relation)) {
                return true;
            }
        }

        return false;
    }

    private static function store()
    {
        return new SitemapStore(
            storage_path('app/sitemaps'),
            (int) config('sitemap.max_urls', 10000)
        );
    }

    private static function xmlOrMissing(SitemapStore $store, $relative)
    {
        $contents = $store->readLive($relative);
        if ($contents === null || $contents === '') {
            abort(404);
        }

        return self::xml($contents);
    }

    private static function xml($contents)
    {
        return response($contents, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
            'X-Robots-Tag' => 'noindex, follow',
        ]);
    }

    private static function legacyRelative($filePath)
    {
        if (preg_match('#^sitemap/(?:[a-z]{2}/)?[a-z0-9_]+(?:-index)?(?:-\\d+)?\\.xml$#', $filePath)) {
            return $filePath;
        }

        return null;
    }

    private static function isNewLeaf($filePath)
    {
        return (bool) preg_match('#^sitemap/[a-z0-9_]+\\.xml$#', $filePath);
    }

    private static function manifestIsFlat(SitemapStore $store)
    {
        $raw = $store->readLive('manifest.json');
        if ($raw === null || $raw === '') {
            return false;
        }
        $manifest = json_decode($raw, true);

        return is_array($manifest) && ! empty($manifest['files']);
    }
}
