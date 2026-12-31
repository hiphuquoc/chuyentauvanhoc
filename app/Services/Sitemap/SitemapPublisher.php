<?php

namespace App\Services\Sitemap;

/**
 * Gom URL thành file lá phẳng rồi công bố một lần.
 * Tên file: {nhóm}.xml hoặc {nhóm}_{trang}.xml. Nhóm đã gồm ngôn ngữ khi cần.
 */
class SitemapPublisher
{
    /** @var SitemapStore */
    private $store;

    /** @var string */
    private $baseUrl;

    /** @var bool */
    private $withImage;

    public function __construct(SitemapStore $store, $baseUrl, $withImage = false)
    {
        $this->store = $store;
        $this->baseUrl = rtrim((string) $baseUrl, '/');
        $this->withImage = (bool) $withImage;
    }

    /**
     * @param  iterable<string, iterable<array{loc: string, lastmod?: ?string, image?: ?string, title?: ?string}>>  $groups
     * @return array{files: int, urls: int}
     */
    public function publishGroups($groups)
    {
        $staging = $this->store->begin();
        $files = [];
        $index = [];
        $urlCount = 0;

        try {
            foreach ($groups as $group => $urls) {
                $group = $this->safeGroup($group);
                if ($group === '') {
                    continue;
                }
                $written = $this->writeGroup($staging, $group, $urls);
                foreach ($written as $leaf) {
                    $files[] = $leaf['file'];
                    $index[] = [
                        'loc' => $this->baseUrl.'/'.$leaf['file'],
                        'lastmod' => $leaf['lastmod'],
                    ];
                    $urlCount += $leaf['urls'];
                }
            }

            if ($urlCount < 1 || $index === []) {
                throw new \RuntimeException('Không có URL để công bố sitemap.');
            }

            if (count($index) === 1 && $urlCount <= $this->store->maxUrls()) {
                $only = $files[0];
                $contents = file_get_contents($staging.'/'.$only);
                if ($contents === false) {
                    throw new \RuntimeException('Không đọc được sitemap vừa ghi.');
                }
                $this->store->write($staging, 'sitemap.xml', $contents);
                $files = ['sitemap.xml'];
            } else {
                $this->store->write($staging, 'sitemap.xml', SitemapXml::sitemapIndex($index));
                $files[] = 'sitemap.xml';
            }

            return $this->store->publish($staging, $files);
        } catch (\Throwable $e) {
            $this->store->abort($staging);
            throw $e;
        }
    }

    public function leafName($group, $page, $pages)
    {
        $group = $this->safeGroup($group);
        if ((int) $pages <= 1) {
            return 'sitemap/'.$group.'.xml';
        }

        return 'sitemap/'.$group.'_'.(int) $page.'.xml';
    }

    private function writeGroup($staging, $group, $urls)
    {
        $max = $this->store->maxUrls();
        $page = 1;
        $buffer = '';
        $count = 0;
        $bytes = 0;
        $lastmod = null;
        $chunks = [];
        $open = SitemapXml::urlsetOpen($this->withImage);
        $close = SitemapXml::urlsetClose();

        foreach ($urls as $url) {
            $entry = SitemapXml::urlEntry($url);
            if ($entry === '') {
                continue;
            }
            $entryBytes = strlen($entry);
            if ($count > 0 && ($count >= $max || ($bytes + $entryBytes + strlen($open) + strlen($close)) > 47185920)) {
                $chunks[] = $this->flushChunk($staging, $group, $page, $open, $buffer, $close, $count, $lastmod);
                $page++;
                $buffer = '';
                $count = 0;
                $bytes = 0;
                $lastmod = null;
            }
            $buffer .= $entry;
            $count++;
            $bytes += $entryBytes;
            if (! empty($url['lastmod']) && ($lastmod === null || strcmp((string) $url['lastmod'], $lastmod) > 0)) {
                $lastmod = (string) $url['lastmod'];
            }
        }
        if ($count > 0) {
            $chunks[] = $this->flushChunk($staging, $group, $page, $open, $buffer, $close, $count, $lastmod);
        }

        $written = [];
        $totalPages = count($chunks);
        foreach ($chunks as $chunk) {
            $file = $this->leafName($group, $chunk['page'], $totalPages);
            $from = rtrim((string) $staging, '/').'/'.$chunk['part'];
            $to = rtrim((string) $staging, '/').'/'.$file;
            if (! rename($from, $to)) {
                throw new \RuntimeException('Không chốt được file sitemap: '.$file);
            }
            $written[] = [
                'file' => $file,
                'urls' => $chunk['urls'],
                'lastmod' => $chunk['lastmod'],
            ];
        }

        return $written;
    }

    private function flushChunk($staging, $group, $page, $open, $buffer, $close, $count, $lastmod)
    {
        $part = 'sitemap/'.$group.'.part'.(int) $page.'.xml';
        $this->store->write($staging, $part, $open.$buffer.$close);

        return [
            'part' => $part,
            'page' => (int) $page,
            'urls' => (int) $count,
            'lastmod' => $lastmod,
        ];
    }

    private function safeGroup($group)
    {
        $group = strtolower(trim((string) $group));
        $group = preg_replace('/[^a-z0-9_]+/', '_', $group) ?: '';

        return trim($group, '_');
    }
}
