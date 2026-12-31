<?php

declare(strict_types=1);

namespace App\Support\Share;

/**
 * Chọn ảnh thật của trang khi SEO chưa có ảnh riêng.
 * Thứ tự: ảnh SEO, ảnh thực thể, ảnh liên kết, rồi ảnh mặc định của site.
 */
final class ShareImage
{
    /** @var list<string> */
    private const FIELDS = [
        'image',
        'image_small',
        'file_cloud',
        'file_cloud_wallpaper',
        'file_cloud_source',
        'thumbnail',
        'avatar',
        'banner',
        'cover',
        'photo',
        'file_cloud_logo',
        'og_image',
        'og_image_override',
    ];

    public static function from(mixed ...$sources): string
    {
        foreach ([true, false] as $requireLocalFile) {
            foreach ($sources as $source) {
                $found = self::search($source, 0, $requireLocalFile);
                if ($found !== '') {
                    return self::readableCloudUrl(self::normalize($found), $found);
                }
            }
        }

        foreach ([
            config('share.default_image'),
            config('image.default'),
            config('schema.image'),
            config('main.avatar_home'),
            config('main.avatar'),
        ] as $fallback) {
            if (! is_string($fallback) || trim($fallback) === '') {
                continue;
            }
            $normalized = self::readableCloudUrl(self::normalize($fallback), $fallback);
            if ($normalized !== '' && ! ShareCard::isWeakSource($normalized)) {
                return $normalized;
            }
        }

        return '';
    }

    private static function search(mixed $node, int $depth, bool $requireLocalFile): string
    {
        if ($depth > 5 || $node === null || $node === '' || is_numeric($node) || is_bool($node)) {
            return '';
        }
        if (is_string($node)) {
            $value = trim($node);

            return $value !== '' && self::accept($value, $requireLocalFile) ? $value : '';
        }
        if ($node instanceof \Illuminate\Support\Collection || is_array($node)) {
            foreach ($node as $child) {
                $found = self::search($child, $depth + 1, $requireLocalFile);
                if ($found !== '') {
                    return $found;
                }
            }

            return '';
        }
        if (! is_object($node)) {
            return '';
        }

        foreach (self::FIELDS as $field) {
            $value = self::read($node, $field);
            if (is_string($value) && trim($value) !== '' && self::accept($value, $requireLocalFile)) {
                return trim($value);
            }
        }

        if (method_exists($node, 'url')) {
            try {
                $url = $node->url();
                if (is_string($url) && trim($url) !== '' && self::accept($url, $requireLocalFile)) {
                    return trim($url);
                }
            } catch (\Throwable) {
                // Quan hệ media không đọc được thì bỏ qua.
            }
        }

        foreach (['seo', 'infoSeo', 'pages', 'infoWallpaper', 'coverMedia', 'ogImage'] as $relation) {
            $found = self::search(self::read($node, $relation), $depth + 1, $requireLocalFile);
            if ($found !== '') {
                return $found;
            }
        }
        foreach (['files', 'images', 'mediaAssets', 'prices', 'wallpapers'] as $relation) {
            $found = self::search(self::read($node, $relation), $depth + 1, $requireLocalFile);
            if ($found !== '') {
                return $found;
            }
        }

        return '';
    }

    private static function read(object $node, string $key): mixed
    {
        try {
            return $node->{$key} ?? null;
        } catch (\Throwable) {
            return null;
        }
    }

    private static function weak(string $value): bool
    {
        $absolute = ShareUrl::absolute(self::normalize($value)) ?? $value;

        return ShareCard::isWeakSource($absolute);
    }

    private static function accept(string $value, bool $requireLocalFile): bool
    {
        if ($requireLocalFile) {
            return self::usable($value);
        }
        if (self::weak($value) || self::knownMissing($value)) {
            return false;
        }

        return true;
    }

    private static function knownMissing(string $value): bool
    {
        $absolute = self::normalize($value);
        if ($absolute === '') {
            return true;
        }
        try {
            return \Illuminate\Support\Facades\Cache::get('share-image:'.hash('sha256', $absolute)) === 0;
        } catch (\Throwable) {
            return false;
        }
    }

    private static function usable(string $value): bool
    {
        if (self::weak($value)) {
            return false;
        }
        $absolute = self::readableCloudUrl(self::normalize($value), $value);
        if ($absolute === '' || ! ShareUrl::isAllowed($absolute)) {
            return false;
        }
        if (self::localFile($absolute)) {
            return true;
        }

        return self::remoteReadable($absolute);
    }

    private static function localFile(string $absolute): bool
    {
        $path = ltrim(rawurldecode((string) parse_url($absolute, PHP_URL_PATH)), '/');
        if ($path === '') {
            return false;
        }
        $files = [public_path($path), storage_path('app/public/'.$path)];
        if (str_starts_with($path, 'storage/')) {
            $tail = substr($path, strlen('storage/'));
            $files[] = storage_path('app/public/'.$tail);
            $files[] = public_path($tail);
        }
        foreach ($files as $file) {
            if (is_file($file) && filesize($file) > 0) {
                return true;
            }
        }

        return false;
    }

    private static function remoteReadable(string $absolute): bool
    {
        if (! ShareUrl::isAllowed($absolute)) {
            return false;
        }
        $key = 'share-image:'.hash('sha256', $absolute);
        try {
            $cached = \Illuminate\Support\Facades\Cache::get($key);
            if ($cached === 1 || $cached === 0) {
                return $cached === 1;
            }
        } catch (\Throwable) {
            $cached = null;
        }

        $ok = false;
        foreach (self::probeUrls($absolute) as $url) {
            if (self::probe($url)) {
                $ok = true;
                break;
            }
        }
        try {
            \Illuminate\Support\Facades\Cache::put($key, $ok ? 1 : 0, $ok ? 86400 : 300);
        } catch (\Throwable) {
            // Không lưu được kết quả dò thì lần sau dò lại.
        }

        return $ok;
    }

    /** @return list<string> */
    private static function probeUrls(string $absolute): array
    {
        $urls = [$absolute];
        $host = ShareUrl::host($absolute);
        $siteHost = ShareUrl::host(ShareUrl::siteRoot());
        $origin = rtrim((string) config('share.public_origin'), '/');
        $path = (string) parse_url($absolute, PHP_URL_PATH);
        if ($origin !== '' && $path !== '' && $path !== '/' && $host !== null && $host === $siteHost) {
            $urls[] = $origin.$path;
        }

        return array_values(array_unique($urls));
    }

    private static function probe(string $url): bool
    {
        try {
            $response = \Illuminate\Support\Facades\Http::timeout(3)
                ->withHeaders(['User-Agent' => 'ShareImage/1.0', 'Accept' => 'image/*,*/*;q=0.8'])
                ->withOptions(['allow_redirects' => ['max' => 3]])
                ->get($url);
        } catch (\Throwable) {
            return false;
        }
        if (! $response->successful()) {
            return false;
        }
        $final = (string) $response->effectiveUri();
        if ($final !== '' && ! ShareUrl::isAllowed($final)) {
            return false;
        }
        $body = $response->body();
        if ($body === '' || strlen($body) > 8_000_000) {
            return false;
        }

        return str_starts_with($body, "\xFF\xD8\xFF")
            || str_starts_with($body, "\x89PNG")
            || str_starts_with($body, 'GIF8')
            || str_starts_with($body, 'RIFF')
            || str_contains(substr($body, 0, 64), 'WEBP');
    }

    public static function normalize(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        if (! preg_match('#^https?://#i', $value)
            && class_exists(\App\Helpers\Image::class)
            && method_exists(\App\Helpers\Image::class, 'getUrlImageCloud')) {
            try {
                $cloud = \App\Helpers\Image::getUrlImageCloud($value);
                if (is_string($cloud) && trim($cloud) !== '') {
                    $value = trim($cloud);
                }
            } catch (\Throwable) {
                // Giữ đường dẫn gốc nếu helper ảnh không dùng được.
            }
        } elseif (! preg_match('#^https?://#i', $value)) {
            $relative = ltrim($value, '/');
            $gcs = rtrim((string) (config('filesystems.disks.gcs.url') ?: env('GCS_PUBLIC_URL', '')), '/');
            if ($gcs === '') {
                $bucket = trim((string) (config('filesystems.disks.gcs.bucket') ?: env('GOOGLE_CLOUD_STORAGE_BUCKET', '')), '"');
                if ($bucket !== '') {
                    $gcs = 'https://storage.googleapis.com/'.$bucket;
                }
            }
            if ($gcs !== '' && $relative !== '' && ! str_starts_with($relative, 'storage/') && ! str_starts_with($relative, 'images/')) {
                $value = $gcs.'/'.$relative;
            }
        }

        return ShareUrl::absolute($value) ?? $value;
    }

    private static function readableCloudUrl(string $absolute, string $original): string
    {
        if ($absolute === '' || self::localFile($absolute) || self::remoteReadable($absolute)) {
            return $absolute;
        }
        foreach (self::cloudAlternates($absolute, $original) as $candidate) {
            if ($candidate !== $absolute && self::remoteReadable($candidate)) {
                return $candidate;
            }
        }

        return $absolute;
    }

    /** @return list<string> */
    private static function cloudAlternates(string $absolute, string $original): array
    {
        $path = ltrim((string) parse_url($absolute, PHP_URL_PATH), '/');
        if ($path === '' && ! preg_match('#^https?://#i', $original)) {
            $path = ltrim($original, '/');
        }
        if ($path === '') {
            return [];
        }
        $buckets = [];
        $host = ShareUrl::host($absolute);
        if (is_string($host) && str_ends_with($host, '.storage.googleapis.com')) {
            $buckets[] = substr($host, 0, -strlen('.storage.googleapis.com'));
            if (str_starts_with($path, $buckets[0].'/')) {
                $path = substr($path, strlen($buckets[0]) + 1);
            }
        }
        foreach ([
            (string) config('filesystems.disks.gcs.bucket'),
            (string) env('GCS_BUCKET', ''),
            (string) env('GOOGLE_CLOUD_STORAGE_BUCKET', ''),
            (string) config('share.default_image'),
            (string) config('schema.image'),
            (string) config('image.default'),
        ] as $hint) {
            $hint = trim($hint, " \t\"'");
            if ($hint === '') {
                continue;
            }
            if (! preg_match('#^https?://#i', $hint)) {
                $buckets[] = $hint;
                continue;
            }
            $hintHost = ShareUrl::host($hint);
            if (is_string($hintHost) && str_ends_with($hintHost, '.storage.googleapis.com')) {
                $buckets[] = substr($hintHost, 0, -strlen('.storage.googleapis.com'));
            }
            $hintPath = ltrim((string) parse_url($hint, PHP_URL_PATH), '/');
            if ($hintHost === 'storage.googleapis.com' && str_contains($hintPath, '/')) {
                $buckets[] = explode('/', $hintPath, 2)[0];
            }
        }
        $urls = [];
        foreach (array_unique(array_filter($buckets)) as $bucket) {
            $urls[] = 'https://storage.googleapis.com/'.$bucket.'/'.$path;
            $urls[] = 'https://'.$bucket.'.storage.googleapis.com/'.$path;
        }

        return $urls;
    }
}
