<?php

declare(strict_types=1);

namespace App\Support\Share;

/**
 * Chuẩn hóa URL ảnh và trang về địa chỉ http(s) tuyệt đối.
 * Loại đường dẫn ổ đĩa, tiền tố /public và URL bị dán sau public_path.
 */
final class ShareUrl
{
    public static function siteRoot(): string
    {
        if (! app()->runningInConsole()) {
            try {
                $root = request()->getSchemeAndHttpHost();
                if (is_string($root) && $root !== '') {
                    return rtrim($root, '/');
                }
            } catch (\Throwable) {
                // Console hoặc request chưa sẵn sàng thì dùng APP_URL.
            }
        }

        return rtrim((string) config('app.url'), '/');
    }

    public static function absolute(?string $value, ?string $siteRoot = null): ?string
    {
        $value = trim((string) $value);
        if ($value === '' || str_starts_with($value, 'data:') || str_starts_with($value, 'javascript:')) {
            return null;
        }

        $embedded = self::embeddedHttpUrl($value);
        if ($embedded !== null) {
            $value = $embedded;
        }

        if (str_starts_with($value, '//')) {
            $value = 'https:'.$value;
        }

        if (preg_match('#^https?://#i', $value) === 1) {
            return self::cleanAbsolute($value);
        }

        $path = str_replace('\\', '/', $value);
        $path = preg_replace('#^/public/#', '/', $path) ?? $path;
        $path = preg_replace('#^public/#', '', $path) ?? $path;
        $path = '/'.ltrim($path, '/');

        $root = rtrim($siteRoot ?: self::siteRoot(), '/');
        if ($root === '') {
            return null;
        }

        return self::cleanAbsolute($root.$path);
    }

    public static function host(?string $url): ?string
    {
        $host = parse_url((string) $url, PHP_URL_HOST);

        return is_string($host) && $host !== '' ? strtolower($host) : null;
    }

    /** @return list<string> */
    public static function allowedHosts(): array
    {
        $hosts = [];
        foreach ([
            self::siteRoot(),
            (string) config('app.url'),
            (string) config('share.default_image'),
            (string) config('share.public_origin'),
            (string) config('schema.logo'),
            (string) config('schema.image'),
            (string) config('image.default'),
        ] as $candidate) {
            $host = self::host(self::absolute($candidate) ?? $candidate);
            if ($host) {
                $hosts[] = $host;
            }
        }

        foreach ((array) config('share.allowed_hosts', []) as $host) {
            $host = strtolower(trim((string) $host));
            if ($host !== '') {
                $hosts[] = $host;
            }
        }

        $hosts[] = 'storage.googleapis.com';

        return array_values(array_unique($hosts));
    }

    public static function isAllowed(?string $url): bool
    {
        $absolute = self::absolute($url);
        if ($absolute === null) {
            return false;
        }
        $host = self::host($absolute);
        if ($host === null) {
            return false;
        }
        if (in_array($host, self::allowedHosts(), true)) {
            return true;
        }

        return str_ends_with($host, '.storage.googleapis.com');
    }

    private static function embeddedHttpUrl(string $value): ?string
    {
        if (preg_match('#https?://[^\s"\']+#i', $value, $match) !== 1) {
            return null;
        }
        if (preg_match('#^https?://#i', $value) === 1) {
            return null;
        }

        return $match[0];
    }

    private static function cleanAbsolute(string $url): ?string
    {
        $parts = parse_url($url);
        if (! is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }
        $scheme = strtolower((string) $parts['scheme']);
        if ($scheme !== 'http' && $scheme !== 'https') {
            return null;
        }

        return $url;
    }
}
