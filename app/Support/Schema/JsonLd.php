<?php

declare(strict_types=1);

namespace App\Support\Schema;

/**
 * Một chỗ encode JSON-LD. Cờ HEX chặn thoát thẻ script khi tiêu đề có dấu ngoặc.
 */
final class JsonLd
{
    public static function encode(array $data): string
    {
        $json = json_encode(
            $data,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );

        return is_string($json) ? $json : '{}';
    }

    public static function script(array $data): string
    {
        return '<script type="application/ld+json">'.self::encode($data).'</script>';
    }

    /**
     * @param  list<array<string, mixed>>  $nodes
     * @return array<string, mixed>
     */
    public static function graph(array $nodes): array
    {
        return [
            '@context' => 'https://schema.org',
            '@graph' => array_values($nodes),
        ];
    }
}
