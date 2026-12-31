<?php

declare(strict_types=1);

namespace App\Support\Share;

use Illuminate\Support\Facades\Http;

/**
 * Ảnh chia sẻ JPEG 1200x630, cùng tên miền với trang.
 * Ứng dụng nhắn tin đọc được JPEG ổn định hơn WebP, PNG nặng hoặc SVG.
 */
final class ShareCard
{
    public const WIDTH = 1200;

    public const HEIGHT = 630;

    public static function publicUrl(?string $source): string
    {
        $absolute = ShareUrl::absolute($source);
        if ($absolute === null || self::isWeakSource($absolute)) {
            $absolute = ShareUrl::absolute(self::defaultImage());
        }
        if ($absolute === null || self::isWeakSource($absolute)) {
            $absolute = ShareUrl::siteRoot().'/';
        }
        if (str_contains($absolute, '/share-card.jpg')) {
            return $absolute;
        }

        $query = http_build_query([
            'u' => $absolute,
            's' => self::sign($absolute),
            'v' => '8',
        ], '', '&', PHP_QUERY_RFC3986);

        return ShareUrl::siteRoot().'/share-card.jpg?'.$query;
    }

    public static function sign(string $source): string
    {
        return hash_hmac('sha256', $source, self::secret());
    }

    public static function valid(?string $source, ?string $signature): bool
    {
        $source = trim((string) $source);
        $signature = trim((string) $signature);
        if ($source === '' || $signature === '' || ! ShareUrl::isAllowed($source)) {
            return false;
        }

        return hash_equals(self::sign($source), $signature);
    }

    public static function jpeg(string $source): string
    {
        $source = ShareUrl::absolute($source) ?? $source;
        $cache = self::cachePath($source);
        if (is_file($cache) && filesize($cache) > 4000) {
            $cached = file_get_contents($cache);
            if (is_string($cached) && str_starts_with($cached, "\xFF\xD8\xFF")) {
                return $cached;
            }
        }

        $jpeg = null;
        $fromPhoto = false;
        if (! self::isWeakSource($source)) {
            $jpeg = self::render($source);
            $fromPhoto = $jpeg !== null;
        }
        if ($jpeg === null) {
            foreach (self::fallbackSources($source) as $fallback) {
                $jpeg = self::render($fallback);
                if ($jpeg !== null) {
                    $fromPhoto = true;
                    break;
                }
            }
        }
        if ($jpeg === null) {
            $jpeg = self::brandedFallback();
        }

        if ($fromPhoto) {
            self::store($cache, $jpeg);
        }

        return $jpeg;
    }


    public static function logoUrl(): string
    {
        $cacheKey = 'share-logo:'.hash('sha256', ShareUrl::siteRoot().'|'.(string) config('schema.logo').'|'.(string) config('app.url'));
        try {
            $cached = \Illuminate\Support\Facades\Cache::get($cacheKey);
            if (is_string($cached)) {
                return $cached;
            }
        } catch (\Throwable) {
            $cached = null;
        }
        $resolved = self::resolveLogoUrl();
        try {
            \Illuminate\Support\Facades\Cache::put($cacheKey, $resolved, 600);
        } catch (\Throwable) {
            // Cache lỗi không được làm mất logo đã chọn.
        }

        return $resolved;
    }

    private static function resolveLogoUrl(): string
    {
        foreach (self::logoCandidates() as $candidate) {
            foreach (self::pathVariants($candidate) as $variant) {
                $absolute = ShareUrl::absolute($variant);
                if ($absolute === null || ! self::usableLogoUrl($absolute, false)) {
                    continue;
                }
                if (self::download($absolute) !== null) {
                    return $absolute;
                }
            }
        }
        $discovered = self::discoverLocalImage();
        if (is_string($discovered) && self::usableLogoUrl($discovered, true) && self::download($discovered) !== null) {
            return $discovered;
        }

        return '';
    }

    /** @return list<string> */
    private static function logoCandidates(): array
    {
        $candidates = [
            (string) config('schema.logo'),
            (string) config('branding.logo'),
            (string) config('main_'.config('app.name').'.logo_main'),
            (string) config('main.logo_square'),
            (string) config('main.logo'),
            (string) env('APP_LOGO', ''),
        ];
        if (class_exists(\App\Support\BrandMark::class) && method_exists(\App\Support\BrandMark::class, 'data')) {
            try {
                $mark = \App\Support\BrandMark::data();
                if (is_array($mark) && ! empty($mark['logo_url'])) {
                    array_unshift($candidates, (string) $mark['logo_url']);
                }
            } catch (\Throwable) {
                // Logo landing không đọc được thì bỏ qua.
            }
        }
        if (function_exists('site_logo_url')) {
            try {
                $candidates[] = (string) site_logo_url();
            } catch (\Throwable) {
                // Logo dự án không đọc được thì bỏ qua.
            }
        }
        $base = rtrim((string) config('landing.images_base'), '/');
        $file = ltrim((string) config('landing.logo_file'), '/');
        if ($base !== '' && $file !== '') {
            $candidates[] = $base.'/'.$file;
        }

        return array_values(array_filter(array_map('trim', $candidates)));
    }

    private static function usableLogoUrl(string $url, bool $discovered): bool
    {
        if (self::isWeakSource($url) || ! self::isLogoSource($url)) {
            return false;
        }
        if (! self::usableFallbackHost($url) || self::namesAnotherBrand($url) || self::foreignTemplateLogo($url)) {
            return false;
        }
        if ($discovered && ! self::logoFitsSite($url)) {
            return false;
        }

        return true;
    }

    private static function foreignTemplateLogo(string $url): bool
    {
        $file = strtolower(basename((string) (parse_url($url, PHP_URL_PATH) ?: $url)));
        if (! str_contains($file, 'logo-share')) {
            return false;
        }
        $own = (string) preg_replace('/[^a-z0-9]+/', '', strtolower(config('schema.name').' '.config('app.name').' '.(ShareUrl::host(ShareUrl::siteRoot()) ?: '')));

        return ! str_contains($own, 'hitour');
    }

    private static function logoFitsSite(string $name): bool
    {
        $haystack = (string) preg_replace('/[^a-z0-9]+/', '', strtolower($name));
        foreach ([
            (string) config('schema.name'),
            (string) config('app.name'),
            (string) (ShareUrl::host(ShareUrl::siteRoot()) ?: ''),
        ] as $value) {
            $token = (string) preg_replace('/[^a-z0-9]+/', '', strtolower($value));
            $token = preg_replace('/(com|net|vn|org)$/', '', $token) ?: $token;
            if (strlen($token) >= 4 && str_contains($haystack, $token)) {
                return true;
            }
        }

        return false;
    }

    public static function isWeakSource(?string $source): bool
    {
        $source = trim((string) $source);
        if ($source === '') {
            return true;
        }
        $path = strtolower((string) parse_url($source, PHP_URL_PATH));
        if ($path === '' || $path === '/') {
            return true;
        }

        return (bool) preg_match('/image-default|default[-_]?\d+x\d+|placeholder|no[-_]?image|background-of-image|dummy\.|favicon|apple[-_]?touch|empty-cart|bg-wave|\/svg\//i', $path);
    }


    public static function isLogoSource(?string $source): bool
    {
        $path = strtolower((string) parse_url((string) $source, PHP_URL_PATH));

        return $path !== '' && (bool) preg_match('/(?:^|[\/_-])logo(?:[\/_.-]|$)/', $path);
    }

    /**
     * @param  \GdImage|resource  $image
     */
    private static function renderLogo($image): ?string
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $canvas = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        $bg = imagecolorallocate($canvas, 18, 32, 56);
        $panel = imagecolorallocate($canvas, 28, 48, 78);
        $fg = imagecolorallocate($canvas, 236, 240, 245);
        $muted = imagecolorallocate($canvas, 186, 198, 214);
        $accent = imagecolorallocate($canvas, 232, 176, 74);
        imagefilledrectangle($canvas, 0, 0, self::WIDTH, self::HEIGHT, $bg);
        imagefilledrectangle($canvas, 0, 0, 18, self::HEIGHT, $accent);
        imagefilledrectangle($canvas, 56, 48, 1144, 582, $panel);

        $box = 280;
        $scale = min($box / max(1, $width), $box / max(1, $height));
        $drawW = max(1, (int) round($width * $scale));
        $drawH = max(1, (int) round($height * $scale));
        $dstX = (int) ((self::WIDTH - $drawW) / 2);
        $dstY = 78;
        imagealphablending($canvas, true);
        imagecopyresampled($canvas, $image, $dstX, $dstY, 0, 0, $drawW, $drawH, $width, $height);

        $label = trim((string) (config('schema.name') ?: config('app.name') ?: 'Website'));
        $host = (string) (ShareUrl::host(ShareUrl::siteRoot()) ?: '');
        $font = self::fontPath();
        if ($font !== null && function_exists('imagettftext')) {
            self::drawWrappedCentered($canvas, $font, 28, 430, 1000, $fg, $label, 2);
            if ($host !== '') {
                $box = imagettfbbox(16, 0, $font, $host);
                $hostWidth = is_array($box) ? abs($box[2] - $box[0]) : 0;
                imagettftext($canvas, 16, 0, (int) ((self::WIDTH - $hostWidth) / 2), 530, $muted, $font, $host);
            }
        } else {
            imagestring($canvas, 5, 96, 430, self::ascii($label), $fg);
        }

        ob_start();
        imagejpeg($canvas, null, (int) config('share.quality', 82));
        imagedestroy($canvas);
        $jpeg = ob_get_clean();

        return is_string($jpeg) && strlen($jpeg) > 4000 ? $jpeg : null;
    }

    private static function render(string $source): ?string
    {
        $bytes = self::download($source);
        if ($bytes === null) {
            return null;
        }
        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            return null;
        }

        $width = imagesx($image);
        $height = imagesy($image);
        if ($width < 32 || $height < 32 || $width > 8000 || $height > 8000) {
            imagedestroy($image);

            return null;
        }
        if (! self::isLogoSource($source) && self::isBlankImage($image)) {
            imagedestroy($image);

            return null;
        }
        if (self::isLogoSource($source)) {
            $jpeg = self::renderLogo($image);
            imagedestroy($image);

            return $jpeg;
        }
        $scale = max(self::WIDTH / $width, self::HEIGHT / $height);
        $targetW = max(self::WIDTH, (int) ceil($width * $scale));
        $targetH = max(self::HEIGHT, (int) ceil($height * $scale));
        $resized = imagecreatetruecolor($targetW, $targetH);
        imagealphablending($resized, true);
        $white = imagecolorallocate($resized, 255, 255, 255);
        imagefilledrectangle($resized, 0, 0, $targetW, $targetH, $white);
        imagecopyresampled($resized, $image, 0, 0, 0, 0, $targetW, $targetH, $width, $height);
        imagedestroy($image);

        $canvas = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        $srcX = (int) max(0, floor(($targetW - self::WIDTH) / 2));
        $srcY = (int) max(0, floor(($targetH - self::HEIGHT) / 2));
        imagecopy($canvas, $resized, 0, 0, $srcX, $srcY, self::WIDTH, self::HEIGHT);
        imagedestroy($resized);

        ob_start();
        imagejpeg($canvas, null, (int) config('share.quality', 82));
        imagedestroy($canvas);
        $jpeg = ob_get_clean();

        return is_string($jpeg) && strlen($jpeg) > 4000 ? $jpeg : null;
    }


    /**
     * @param  \GdImage|resource  $image
     */
    private static function isBlankImage($image): bool
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $stepX = max(1, intdiv($width, 36));
        $stepY = max(1, intdiv($height, 20));
        $sum = 0.0;
        $sumSq = 0.0;
        $count = 0;
        for ($y = 0; $y < $height; $y += $stepY) {
            for ($x = 0; $x < $width; $x += $stepX) {
                $rgb = imagecolorat($image, $x, $y);
                $value = ((($rgb >> 16) & 255) + (($rgb >> 8) & 255) + ($rgb & 255)) / 3;
                $sum += $value;
                $sumSq += $value * $value;
                $count++;
            }
        }
        if ($count === 0) {
            return true;
        }
        $avg = $sum / $count;
        $variance = ($sumSq / $count) - ($avg * $avg);

        return ($avg >= 248 && $variance < 12) || ($avg <= 8 && $variance < 12);
    }

    private static function usableFallbackHost(?string $url): bool
    {
        $host = ShareUrl::host((string) $url);
        if ($host === null) {
            return false;
        }
        foreach ([
            ShareUrl::siteRoot(),
            (string) config('app.url'),
            (string) config('share.public_origin'),
        ] as $candidate) {
            if ($host === ShareUrl::host($candidate)) {
                return true;
            }
        }

        return $host === 'storage.googleapis.com' || str_ends_with($host, '.storage.googleapis.com');
    }


    private static function namesAnotherBrand(string $value): bool
    {
        $file = strtolower(basename((string) (parse_url($value, PHP_URL_PATH) ?: $value)));
        $own = (string) preg_replace('/[^a-z0-9]+/', '', strtolower(config('schema.name').' '.config('app.name').' '.(ShareUrl::host(ShareUrl::siteRoot()) ?: '')));
        foreach (['hoptackinhdoanh', 'hitour', 'condaolife', 'zenpot', 'wallsora', 'wrpfvietnam', 'vitravel', 'ninedashline', 'paracelislands', 'websitekiengiang', 'chuyentauvanhoc', 'liendoancutathehinh'] as $brand) {
            if (str_contains($file, $brand) && ! str_contains($own, $brand)) {
                return true;
            }
        }

        return false;
    }

    private static function localImageIsBlank(string $file): bool
    {
        if (! is_file($file) || filesize($file) > 8_000_000) {
            return false;
        }
        $bytes = file_get_contents($file);
        if (! is_string($bytes) || $bytes === '') {
            return false;
        }
        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            return false;
        }
        $blank = self::isBlankImage($image);
        imagedestroy($image);

        return $blank;
    }


    private static function discoverFitsSite(string $name): bool
    {
        if (self::isLogoSource($name)) {
            return self::logoFitsSite($name) && ! self::foreignTemplateLogo($name);
        }
        if (! preg_match('/banner|slider|cover|hero|wallpaper/i', $name)) {
            return false;
        }
        $haystack = (string) preg_replace('/[^a-z0-9]+/', '', strtolower($name));
        foreach ([
            (string) config('schema.name'),
            (string) config('app.name'),
            (string) (ShareUrl::host(ShareUrl::siteRoot()) ?: ''),
        ] as $value) {
            $token = (string) preg_replace('/[^a-z0-9]+/', '', strtolower($value));
            $token = preg_replace('/(com|net|vn|org)$/', '', $token) ?: $token;
            if (strlen($token) >= 4 && str_contains($haystack, $token)) {
                return true;
            }
        }

        return false;
    }

    private static function download(string $source): ?string
    {
        $local = self::readLocal($source);
        if ($local !== null) {
            return $local;
        }

        foreach (self::remoteCandidates($source) as $candidate) {
            $body = self::httpGet($candidate);
            if ($body !== null) {
                return $body;
            }
        }

        return null;
    }

    /** @return list<string> */
    private static function remoteCandidates(string $source): array
    {
        $urls = [];
        if (ShareUrl::isAllowed($source) && self::hostIsPublic($source)) {
            $urls[] = $source;
        }
        $origin = rtrim((string) config('share.public_origin'), '/');
        $path = (string) parse_url($source, PHP_URL_PATH);
        $host = ShareUrl::host($source);
        $siteHost = ShareUrl::host(ShareUrl::siteRoot());
        if ($origin !== '' && $path !== '' && $path !== '/' && $host !== null && $host === $siteHost) {
            $urls[] = $origin.$path;
        }

        return array_values(array_unique($urls));
    }

    private static function httpGet(string $source): ?string
    {
        if (! ShareUrl::isAllowed($source) || ! self::hostIsPublic($source)) {
            return null;
        }
        $path = (string) parse_url($source, PHP_URL_PATH);
        if ($path === '' || $path === '/') {
            return null;
        }

        try {
            $response = Http::timeout(8)
                ->withHeaders(['User-Agent' => 'ShareCard/1.0', 'Accept' => 'image/*,*/*;q=0.8'])
                ->withOptions(['allow_redirects' => ['max' => 3]])
                ->get($source);
        } catch (\Throwable) {
            return null;
        }

        if (! $response->successful()) {
            return null;
        }
        $final = (string) $response->effectiveUri();
        if ($final !== '' && ! ShareUrl::isAllowed($final)) {
            return null;
        }
        $body = $response->body();
        if ($body === '' || strlen($body) > 8_000_000 || ! self::looksLikeImage($body)) {
            return null;
        }

        return $body;
    }

    private static function readLocal(string $source): ?string
    {
        $host = ShareUrl::host($source);
        $siteHost = ShareUrl::host(ShareUrl::siteRoot());
        $appHost = ShareUrl::host((string) config('app.url'));
        $originHost = ShareUrl::host((string) config('share.public_origin'));
        if ($host === null || ! in_array($host, array_filter([$siteHost, $appHost, $originHost]), true)) {
            return null;
        }
        $path = (string) parse_url($source, PHP_URL_PATH);
        if ($path === '' || $path === '/') {
            return null;
        }
        $relative = ltrim(rawurldecode($path), '/');
        $candidates = [
            public_path($relative),
            storage_path('app/public/'.$relative),
            public_path('storage/'.$relative),
        ];
        if (str_starts_with($relative, 'storage/')) {
            $tail = substr($relative, strlen('storage/'));
            $candidates[] = storage_path('app/public/'.$tail);
            $candidates[] = public_path($tail);
        }
        if (str_starts_with($relative, 'public/')) {
            $candidates[] = public_path(substr($relative, strlen('public/')));
        }
        foreach (array_unique($candidates) as $file) {
            if (is_file($file) && filesize($file) > 0 && filesize($file) <= 8_000_000) {
                $bytes = file_get_contents($file);
                if (is_string($bytes) && self::looksLikeImage($bytes)) {
                    return $bytes;
                }
            }
        }

        return null;
    }

    /** @return list<string> */
    private static function fallbackSources(string $current): array
    {
        $sources = [];
        foreach ([
            self::logoUrl(),
            self::defaultImage(),
            (string) config('schema.logo'),
            (string) config('schema.image'),
            (string) config('main_'.config('app.name').'.logo_main'),
            (string) config('main.logo_square'),
            (string) (ShareUrl::host((string) config('main.avatar_home')) === ShareUrl::host(ShareUrl::siteRoot()) || ShareUrl::host((string) config('main.avatar_home')) === ShareUrl::host((string) config('share.public_origin')) ? config('main.avatar_home') : ''),
            (string) config('seo.og_image'),
            (string) config('seo.site.default_og_image'),
            (string) env('APP_LOGO', ''),
        ] as $candidate) {
            foreach (self::pathVariants($candidate) as $variant) {
                $absolute = ShareUrl::absolute($variant);
                if ($absolute && $absolute !== $current && ! self::isWeakSource($absolute) && self::usableFallbackHost($absolute) && ! self::namesAnotherBrand($absolute)) {
                    $sources[] = $absolute;
                }
            }
        }
        $discovered = self::discoverLocalImage();
        if ($discovered) {
            $sources[] = $discovered;
        }

        return array_values(array_unique($sources));
    }

    /** @return list<string> */
    private static function pathVariants(string $candidate): array
    {
        $candidate = trim($candidate);
        if ($candidate === '') {
            return [];
        }
        $variants = [$candidate];
        $path = ltrim((string) (parse_url($candidate, PHP_URL_PATH) ?: $candidate), '/');
        if ($path !== '' && ! str_starts_with($path, 'storage/') && ! preg_match('#^https?://#i', $candidate)) {
            $variants[] = 'storage/'.$path;
        }

        return $variants;
    }

    private static function discoverLocalImage(): ?string
    {
        $roots = [
            public_path('storage/images/upload'),
            storage_path('app/public/images/upload'),
            public_path('images/upload'),
            public_path('images/sources'),
            public_path('storage/images'),
            public_path('images'),
        ];
        $ranked = [];
        foreach ($roots as $root) {
            if (! is_dir($root)) {
                continue;
            }
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($iterator as $fileInfo) {
                if (! $fileInfo->isFile()) {
                    continue;
                }
                $name = $fileInfo->getFilename();
                $file = $fileInfo->getPathname();
                if (! preg_match('/\.(jpe?g|png|webp)$/i', $name) || self::isWeakSource($name) || self::isWeakSource($file) || self::namesAnotherBrand($name)) {
                    continue;
                }
                if (preg_match('/admin|vendor|icon|sprite|avatar-default/i', $file)) {
                    continue;
                }
                if (! self::discoverFitsSite($name)) {
                    continue;
                }
                $size = (int) $fileInfo->getSize();
                if ($size < 8000 || $size > 8_000_000) {
                    continue;
                }
                $score = $size;
                if (preg_match('/banner|slider|cover|hero|wallpaper/i', $name)) {
                    $score += 5_000_000;
                } elseif (preg_match('/logo/i', $name)) {
                    $score += 1_000_000;
                }
                $ranked[] = [$score, $file, $name];
            }
        }
        usort($ranked, static fn (array $left, array $right): int => $right[0] <=> $left[0]);
        $best = null;
        foreach (array_slice($ranked, 0, 8) as [$score, $file, $name]) {
            if (! self::isLogoSource($name) && self::localImageIsBlank($file)) {
                continue;
            }
            $best = $file;
            break;
        }
        if ($best === null) {
            return null;
        }
        $public = str_replace('\\', '/', public_path());
        $normalized = str_replace('\\', '/', $best);
        if (str_starts_with($normalized, $public.'/')) {
            return ShareUrl::siteRoot().'/'.ltrim(substr($normalized, strlen($public)), '/');
        }
        $storage = str_replace('\\', '/', storage_path('app/public'));
        if (str_starts_with($normalized, $storage.'/')) {
            return ShareUrl::siteRoot().'/storage/'.ltrim(substr($normalized, strlen($storage)), '/');
        }

        return null;
    }

    private static function looksLikeImage(string $bytes): bool
    {
        return str_starts_with($bytes, "\xFF\xD8\xFF")
            || str_starts_with($bytes, "\x89PNG")
            || str_starts_with($bytes, 'RIFF')
            || str_starts_with($bytes, 'GIF8')
            || str_starts_with($bytes, 'BM');
    }

    private static function looksLikePlaceholder($image, int $width, int $height): bool
    {
        if ($width > 900 || $height > 900) {
            return false;
        }
        $sample = imagecreatetruecolor(24, 24);
        imagecopyresampled($sample, $image, 0, 0, 0, 0, 24, 24, $width, $height);
        $colors = [];
        for ($x = 0; $x < 24; $x += 3) {
            for ($y = 0; $y < 24; $y += 3) {
                $rgb = imagecolorat($sample, $x, $y);
                $colors[] = (($rgb >> 16) & 0xFF).'-'.(($rgb >> 8) & 0xFF).'-'.($rgb & 0xFF);
            }
        }
        imagedestroy($sample);

        return count(array_unique($colors)) <= 4;
    }

    private static function hostIsPublic(string $url): bool
    {
        $host = ShareUrl::host($url);
        if ($host === null) {
            return false;
        }
        if ($host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.test') || str_ends_with($host, '.baseos.net')) {
            return true;
        }
        $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : gethostbyname($host);
        if (! is_string($ip) || $ip === $host && ! filter_var($host, FILTER_VALIDATE_IP)) {
            return true;
        }

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }

    private static function brandedFallback(): string
    {
        $canvas = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        $bg = imagecolorallocate($canvas, 18, 32, 56);
        $panel = imagecolorallocate($canvas, 28, 48, 78);
        $fg = imagecolorallocate($canvas, 236, 240, 245);
        $muted = imagecolorallocate($canvas, 186, 198, 214);
        $accent = imagecolorallocate($canvas, 232, 176, 74);
        imagefilledrectangle($canvas, 0, 0, self::WIDTH, self::HEIGHT, $bg);
        imagefilledrectangle($canvas, 0, 0, 18, self::HEIGHT, $accent);
        imagefilledrectangle($canvas, 56, 72, 1144, 558, $panel);

        $label = trim((string) (config('schema.name') ?: config('app.name') ?: 'Website'));
        $description = trim((string) (config('schema.description') ?: ''));
        $host = (string) (ShareUrl::host(ShareUrl::siteRoot()) ?: '');
        $font = self::fontPath();
        if ($font !== null && function_exists('imagettftext')) {
            self::drawWrapped($canvas, $font, 42, 96, 250, 980, $fg, $label, 2);
            imagefilledrectangle($canvas, 96, 292, 280, 300, $accent);
            if ($description !== '') {
                self::drawWrapped($canvas, $font, 22, 96, 360, 980, $muted, $description, 3);
            }
            if ($host !== '') {
                imagettftext($canvas, 18, 0, 96, 520, $muted, $font, $host);
            }
        } else {
            imagestring($canvas, 5, 96, 290, self::ascii($label), $fg);
        }
        ob_start();
        imagejpeg($canvas, null, 82);
        imagedestroy($canvas);
        $jpeg = ob_get_clean();

        return is_string($jpeg) ? $jpeg : '';
    }


    private static function drawWrappedCentered($canvas, string $font, int $size, int $y, int $maxWidth, int $color, string $text, int $maxLines): void
    {
        $words = preg_split('/\s+/u', trim($text)) ?: [];
        $lines = [];
        $current = '';
        foreach ($words as $word) {
            $trial = $current === '' ? $word : $current.' '.$word;
            $box = imagettfbbox($size, 0, $font, $trial);
            $width = is_array($box) ? abs($box[2] - $box[0]) : 0;
            if ($width > $maxWidth && $current !== '') {
                $lines[] = $current;
                $current = $word;
                if (count($lines) >= $maxLines) {
                    break;
                }
            } else {
                $current = $trial;
            }
        }
        if ($current !== '' && count($lines) < $maxLines) {
            $lines[] = $current;
        }
        foreach ($lines as $index => $line) {
            $box = imagettfbbox($size, 0, $font, $line);
            $width = is_array($box) ? abs($box[2] - $box[0]) : 0;
            $x = (int) ((self::WIDTH - $width) / 2);
            imagettftext($canvas, $size, 0, $x, $y + ($index * ($size + 16)), $color, $font, $line);
        }
    }

    private static function drawWrapped($canvas, string $font, int $size, int $x, int $y, int $maxWidth, int $color, string $text, int $maxLines): void
    {
        $words = preg_split('/\s+/u', trim($text)) ?: [];
        $lines = [];
        $current = '';
        foreach ($words as $word) {
            $trial = $current === '' ? $word : $current.' '.$word;
            $box = imagettfbbox($size, 0, $font, $trial);
            $width = is_array($box) ? abs($box[2] - $box[0]) : 0;
            if ($width > $maxWidth && $current !== '') {
                $lines[] = $current;
                $current = $word;
                if (count($lines) >= $maxLines) {
                    break;
                }
            } else {
                $current = $trial;
            }
        }
        if ($current !== '' && count($lines) < $maxLines) {
            $lines[] = $current;
        }
        foreach ($lines as $index => $line) {
            imagettftext($canvas, $size, 0, $x, $y + ($index * ($size + 16)), $color, $font, $line);
        }
    }

    private static function ascii(string $value): string
    {
        $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);

        return is_string($converted) && $converted !== '' ? $converted : 'Website';
    }

    private static function fontPath(): ?string
    {
        foreach ([
            resource_path('fonts/DejaVuSans.ttf'),
            public_path('fonts/DejaVuSans.ttf'),
            '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
            '/usr/share/fonts/truetype/liberation/LiberationSans-Regular.ttf',
        ] as $font) {
            if (is_file($font)) {
                return $font;
            }
        }

        return null;
    }

    private static function store(string $cache, string $jpeg): void
    {
        $dir = dirname($cache);
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        if (is_dir($dir) && is_writable($dir)) {
            @file_put_contents($cache, $jpeg, LOCK_EX);
        }
    }

    private static function cachePath(string $source): string
    {
        return storage_path('app/share-cards/'.hash('sha256', $source.'|'.self::WIDTH.'x'.self::HEIGHT.'|v7').'.jpg');
    }

    private static function defaultImage(): string
    {
        foreach ([
            (string) config('share.default_image'),
            (string) config('schema.image'),
            (string) config('schema.logo'),
            (string) config('image.default'),
            (string) config('admin.images.default_750x460'),
            (string) config('seo.og_image'),
            (string) config('seo.site.default_og_image'),
        ] as $candidate) {
            if (trim($candidate) !== '' && ! self::isWeakSource($candidate)) {
                return $candidate;
            }
        }

        return '';
    }

    private static function secret(): string
    {
        $key = (string) config('app.key');

        return $key !== '' ? $key : 'share-card';
    }
}
