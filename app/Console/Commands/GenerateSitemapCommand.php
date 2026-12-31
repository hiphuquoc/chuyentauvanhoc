<?php

namespace App\Console\Commands;

use App\Services\Sitemap\SeoSitemapGenerator;
use App\Services\Sitemap\TableSitemapGenerator;
use Illuminate\Console\Command;

class GenerateSitemapCommand extends Command
{
    protected $signature = 'sitemap:generate {--tries=3 : Số lần thử khi lượt ghi lỗi}';

    protected $description = 'Tạo lại sitemap phẳng. Lỗi thì giữ bản đang phục vụ, không công bố sitemap rỗng.';

    public function handle()
    {
        $this->raiseMemoryLimit();
        $lockPath = storage_path('app/sitemaps/.generate.lock');
        if (! is_dir(dirname($lockPath))) {
            mkdir(dirname($lockPath), 0775, true);
        }
        $lock = fopen($lockPath, 'c');
        if ($lock === false || ! flock($lock, LOCK_EX | LOCK_NB)) {
            $this->warn('Một lượt tạo sitemap khác đang chạy.');

            return 1;
        }

        $tries = max(1, (int) $this->option('tries'));
        $last = null;

        try {
            for ($attempt = 1; $attempt <= $tries; $attempt++) {
                try {
                    $result = $this->generator()->generate();
                    $this->info('Đã công bố '.$result['files'].' file, '.$result['urls'].' URL.');

                    return 0;
                } catch (\Throwable $e) {
                    $last = $e;
                    $this->error('Lượt '.$attempt.' lỗi: '.$e->getMessage());
                    if ($attempt < $tries) {
                        sleep(min(30, $attempt * 5));
                    }
                }
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }

        $this->error('Giữ sitemap đang phục vụ. '.($last ? $last->getMessage() : ''));

        return 1;
    }

    private function generator()
    {
        if ($this->usesRelationTables()) {
            return new TableSitemapGenerator();
        }

        return new SeoSitemapGenerator((bool) config('sitemap.default_locale_only', false));
    }

    private function usesRelationTables()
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

    private function raiseMemoryLimit()
    {
        $limit = (string) ini_get('memory_limit');
        if ($limit === '-1') {
            return;
        }
        $bytes = $this->memoryBytes($limit);
        if ($bytes > 0 && $bytes < 512 * 1024 * 1024) {
            ini_set('memory_limit', '512M');
        }
    }

    private function memoryBytes($limit)
    {
        $limit = trim((string) $limit);
        if ($limit === '' || ! preg_match('/^(\d+)([KMG])?$/i', $limit, $match)) {
            return 0;
        }
        $value = (int) $match[1];
        $unit = strtoupper($match[2] ?? '');
        if ($unit === 'G') {
            return $value * 1024 * 1024 * 1024;
        }
        if ($unit === 'M') {
            return $value * 1024 * 1024;
        }
        if ($unit === 'K') {
            return $value * 1024;
        }

        return $value;
    }
}
