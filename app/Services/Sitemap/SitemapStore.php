<?php

namespace App\Services\Sitemap;

/**
 * Ghi sitemap theo lượt: staging -> kiểm tra -> công bố index sau cùng.
 * Lượt lỗi giữ nguyên bản đang phục vụ. Không công bố sitemap rỗng.
 */
class SitemapStore
{
    /** @var string */
    private $root;

    /** @var int */
    private $maxUrls;

    /** @var int */
    private $maxBytes;

    public function __construct($root, $maxUrls = 10000, $maxBytes = 47185920)
    {
        $this->root = rtrim((string) $root, '/');
        $this->maxUrls = max(1, (int) $maxUrls);
        $this->maxBytes = max(1024, (int) $maxBytes);
    }

    public function root()
    {
        return $this->root;
    }

    public function maxUrls()
    {
        return $this->maxUrls;
    }

    public function livePath($relative)
    {
        return $this->root.'/'.ltrim((string) $relative, '/');
    }

    public function begin()
    {
        $this->ensureDir($this->root);
        $staging = $this->root.'/.staging-'.bin2hex(random_bytes(6));
        $this->ensureDir($staging.'/sitemap');

        return $staging;
    }

    public function write($staging, $relative, $contents)
    {
        $relative = ltrim((string) $relative, '/');
        $path = rtrim((string) $staging, '/').'/'.$relative;
        $this->ensureDir(dirname($path));
        $tmp = $path.'.tmp';
        if (file_put_contents($tmp, $contents) === false) {
            throw new \RuntimeException('Không ghi được file sitemap tạm: '.$relative);
        }
        if (! rename($tmp, $path)) {
            @unlink($tmp);
            throw new \RuntimeException('Không chốt được file sitemap tạm: '.$relative);
        }

        return $path;
    }

    public function abort($staging)
    {
        if (is_string($staging) && $staging !== '' && strpos($staging, $this->root.'/.staging-') === 0) {
            $this->deleteTree($staging);
        }
    }

    /**
     * @param  list<string>  $files  đường dẫn tương đối, gồm sitemap.xml
     * @return array{files: int, urls: int}
     */
    public function publish($staging, array $files)
    {
        $files = array_values(array_unique($files));
        if (! in_array('sitemap.xml', $files, true)) {
            throw new \RuntimeException('Thiếu sitemap.xml trong lượt công bố.');
        }

        $urls = 0;
        foreach ($files as $relative) {
            $path = rtrim((string) $staging, '/').'/'.$relative;
            $urls += $this->validateFile($path, $relative === 'sitemap.xml');
        }
        if ($urls < 1) {
            throw new \RuntimeException('Sitemap rỗng, giữ bản đang phục vụ.');
        }

        foreach ($files as $relative) {
            if ($relative === 'sitemap.xml') {
                continue;
            }
            $this->publishOne($staging, $relative);
        }
        $this->publishOne($staging, 'sitemap.xml');

        $manifest = [
            'published_at' => date('c'),
            'files' => $files,
            'urls' => $urls,
        ];
        $this->write($this->root, 'manifest.json', json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)."\n");
        $this->prune($files);
        $this->abort($staging);

        return ['files' => count($files), 'urls' => $urls];
    }

    public function hasLiveIndex()
    {
        $path = $this->livePath('sitemap.xml');

        return is_file($path) && filesize($path) > 0;
    }

    public function readLive($relative)
    {
        $relative = ltrim((string) $relative, '/');
        if ($relative === '' || strpos($relative, '..') !== false) {
            return null;
        }
        $path = $this->livePath($relative);
        if (! is_file($path)) {
            return null;
        }
        $contents = file_get_contents($path);

        return $contents === false ? null : $contents;
    }

    public function validateFile($path, $isIndex)
    {
        if (! is_file($path)) {
            throw new \RuntimeException('Thiếu file sitemap: '.$path);
        }
        $size = filesize($path);
        if ($size === false || $size < 1 || $size > $this->maxBytes) {
            throw new \RuntimeException('Kích thước sitemap không hợp lệ: '.$path);
        }
        $xml = file_get_contents($path);
        if ($xml === false || strpos($xml, '<') === false) {
            throw new \RuntimeException('Sitemap không phải XML: '.$path);
        }

        $previous = libxml_use_internal_errors(true);
        $doc = simplexml_load_string($xml);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if ($doc === false) {
            throw new \RuntimeException('Sitemap XML không đọc được: '.$path);
        }

        $name = $doc->getName();
        if ($isIndex) {
            if ($name !== 'sitemapindex' && $name !== 'urlset') {
                throw new \RuntimeException('sitemap.xml phải là sitemapindex hoặc urlset.');
            }
        } elseif ($name !== 'urlset') {
            throw new \RuntimeException('File lá phải là urlset: '.$path);
        }

        $locs = $doc->xpath('/*[local-name()="urlset"]/*[local-name()="url"]/*[local-name()="loc"] | /*[local-name()="sitemapindex"]/*[local-name()="sitemap"]/*[local-name()="loc"]') ?: [];
        if (count($locs) < 1) {
            throw new \RuntimeException('Sitemap không có URL: '.$path);
        }
        if (! $isIndex && count($locs) > $this->maxUrls) {
            throw new \RuntimeException('Sitemap vượt số URL cho phép: '.$path);
        }
        if ($isIndex && $name === 'sitemapindex' && count($locs) > 50000) {
            throw new \RuntimeException('Sitemap index vượt 50000 file.');
        }
        foreach ($locs as $loc) {
            $value = trim((string) $loc);
            if (! preg_match('#^https?://#i', $value)) {
                throw new \RuntimeException('URL sitemap không tuyệt đối: '.$value);
            }
        }

        return count($locs);
    }

    private function publishOne($staging, $relative)
    {
        $from = rtrim((string) $staging, '/').'/'.$relative;
        $to = $this->livePath($relative);
        $this->ensureDir(dirname($to));
        $tmp = $to.'.publishing';
        if (! copy($from, $tmp)) {
            throw new \RuntimeException('Không chép được sitemap: '.$relative);
        }
        if (! rename($tmp, $to)) {
            @unlink($tmp);
            throw new \RuntimeException('Không thay được sitemap đang phục vụ: '.$relative);
        }
        @chmod($to, 0664);
    }

    private function prune(array $keep)
    {
        $keepMap = array_fill_keys($keep, true);
        $dir = $this->root.'/sitemap';
        if (! is_dir($dir)) {
            return;
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if (! $file->isFile() || substr($file->getFilename(), -4) !== '.xml') {
                continue;
            }
            $relative = 'sitemap/'.ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($dir))), '/');
            if (! isset($keepMap[$relative])) {
                @unlink($file->getPathname());
            }
        }
    }

    private function ensureDir($dir)
    {
        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new \RuntimeException('Không tạo được thư mục sitemap: '.$dir);
        }
    }

    private function deleteTree($dir)
    {
        if (! is_dir($dir)) {
            return;
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $file) {
            if ($file->isDir()) {
                @rmdir($file->getPathname());
            } else {
                @unlink($file->getPathname());
            }
        }
        @rmdir($dir);
    }
}
