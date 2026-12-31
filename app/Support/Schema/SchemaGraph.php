<?php

declare(strict_types=1);

namespace App\Support\Schema;

use App\Support\Share\ShareCard;
use App\Support\Share\ShareMeta;
use App\Support\Share\ShareUrl;

/**
 * JSON-LD theo loại trang. Không khai báo giá hoặc điểm đánh giá nếu trang không có dữ liệu thật.
 */
final class SchemaGraph
{
    /**
     * @param  array<string, mixed>  $page
     * @return array<string, mixed>
     */
    public static function page(array $page): array
    {
        $url = ShareUrl::absolute((string) ($page['url'] ?? '')) ?: ShareUrl::siteRoot();
        $name = ShareMeta::plain((string) ($page['name'] ?? config('schema.name', config('app.name'))));
        $description = ShareMeta::plain((string) ($page['description'] ?? ''));
        $kind = (string) ($page['kind'] ?? 'website');
        $language = (string) ($page['language'] ?? config('schema.language', 'vi'));
        $image = ShareCard::publicUrl((string) ($page['image'] ?? ''));

        $webPageType = match ($kind) {
            'listing', 'collection' => 'CollectionPage',
            'article', 'blog' => 'WebPage',
            'faq' => 'FAQPage',
            'contact' => 'ContactPage',
            'about' => 'AboutPage',
            'search' => 'SearchResultsPage',
            default => 'WebPage',
        };

        $webPage = self::clean([
            '@type' => $webPageType,
            '@id' => $url.'#webpage',
            'url' => $url,
            'name' => $name,
            'description' => $description !== '' ? $description : null,
            'inLanguage' => $language,
            'isPartOf' => ['@id' => self::site().'#website'],
            'about' => ['@id' => self::site().'#organization'],
            'primaryImageOfPage' => [
                '@type' => 'ImageObject',
                'url' => $image,
                'width' => ShareCard::WIDTH,
                'height' => ShareCard::HEIGHT,
            ],
            'datePublished' => $page['published'] ?? null,
            'dateModified' => $page['modified'] ?? null,
        ]);

        $includeSite = ($page['site_nodes'] ?? true) !== false;
        $nodes = $includeSite
            ? [self::organization(), self::website($language), $webPage]
            : [$webPage];
        $pageIndex = $includeSite ? 2 : 0;

        $crumbs = $page['crumbs'] ?? [];
        if (is_array($crumbs) && $crumbs !== []) {
            $nodes[] = self::breadcrumb($url, $crumbs);
            $webPage['breadcrumb'] = ['@id' => $url.'#breadcrumb'];
            $nodes[$pageIndex] = $webPage;
        }

        $entity = self::entity($kind, $page, $url, $name, $description, $image, $language);
        if ($entity !== null) {
            $nodes[$pageIndex]['mainEntity'] = ['@id' => $entity['@id']];
            $nodes[] = $entity;
        }
        if ($entity === null && in_array($kind, ['website', 'article', 'blog'], true)) {
            $list = self::itemList($page, $url, $name);
            if ($list !== null) {
                $nodes[$pageIndex]['mainEntity'] = ['@id' => $list['@id']];
                $nodes[] = $list;
            }
        }

        $faqs = self::faqNodes($page['faqs'] ?? []);
        if ($faqs !== []) {
            $nodes[] = [
                '@type' => 'FAQPage',
                '@id' => $url.'#faq',
                'mainEntity' => $faqs,
            ];
        }

        return JsonLd::graph($nodes);
    }

    /** @return array<string, mixed> */
    public static function organization(): array
    {
        $type = config('schema.organization_type', 'Organization');
        $logo = ShareUrl::absolute(self::firstConfig([
            'schema.logo',
            'schema.image',
            'main_'.config('app.name').'.logo_main',
            'main.logo_square',
            'seo.site.default_og_image',
            'seo.og_image',
        ]));
        $node = self::clean([
            '@type' => $type,
            '@id' => self::site().'#organization',
            'name' => self::firstConfig([
                'schema.name',
                'main_'.config('app.name').'.company_name',
                'main.webname',
                'company.webname',
                'project.name',
                'app.name',
            ]),
            'url' => self::site(),
            'description' => ShareMeta::plain(self::firstConfig([
                'schema.description',
                'main.description',
                'main_'.config('app.name').'.company_description',
            ])) ?: null,
            'email' => self::firstConfig(['schema.email', 'main_'.config('app.name').'.email', 'project.contact_email']) ?: null,
            'telephone' => self::firstConfig(['schema.telephone', 'main_'.config('app.name').'.hotline']) ?: null,
            'logo' => $logo ? ['@type' => 'ImageObject', 'url' => $logo] : null,
            'image' => $logo,
            'sameAs' => array_values(array_filter((array) (config('schema.same_as') ?: config('main_'.config('app.name').'.socials', [])))),
        ]);
        if (($node['sameAs'] ?? []) === []) {
            unset($node['sameAs']);
        }
        $address = trim(self::firstConfig([
            'schema.address',
            'main_'.config('app.name').'.company_address',
        ]));
        if ($address !== '') {
            $node['address'] = [
                '@type' => 'PostalAddress',
                'streetAddress' => $address,
                'addressCountry' => (string) config('schema.country', 'VN'),
            ];
        }

        return $node;
    }

    /** @return array<string, mixed> */
    public static function website(string $language): array
    {
        return self::clean([
            '@type' => 'WebSite',
            '@id' => self::site().'#website',
            'url' => self::site(),
            'name' => self::firstConfig(['schema.name', 'main.webname', 'company.webname', 'project.name', 'app.name']),
            'description' => ShareMeta::plain(self::firstConfig(['schema.description', 'main.description'])) ?: null,
            'inLanguage' => $language,
            'publisher' => ['@id' => self::site().'#organization'],
        ]);
    }

    /**
     * @param  list<array{name?: string, url?: string}>  $crumbs
     * @return array<string, mixed>
     */
    public static function breadcrumb(string $url, array $crumbs): array
    {
        $items = [];
        $position = 1;
        foreach ($crumbs as $crumb) {
            $name = ShareMeta::plain((string) ($crumb['name'] ?? ''));
            $item = ShareUrl::absolute((string) ($crumb['url'] ?? ''));
            if ($name === '' || $item === null) {
                continue;
            }
            $items[] = [
                '@type' => 'ListItem',
                'position' => $position++,
                'name' => $name,
                'item' => $item,
            ];
        }

        return [
            '@type' => 'BreadcrumbList',
            '@id' => $url.'#breadcrumb',
            'itemListElement' => $items,
        ];
    }

    /**
     * @param  array<string, mixed>  $page
     * @return array<string, mixed>|null
     */
    private static function entity(string $kind, array $page, string $url, string $name, string $description, string $image, string $language): ?array
    {
        return match ($kind) {
            'article', 'blog' => self::clean([
                '@type' => (string) config('schema.article_type', 'Article'),
                '@id' => $url.'#article',
                'headline' => $name,
                'name' => $name,
                'description' => $description !== '' ? $description : null,
                'url' => $url,
                'inLanguage' => $language,
                'image' => [$image],
                'datePublished' => $page['published'] ?? null,
                'dateModified' => $page['modified'] ?? null,
                'author' => ['@id' => self::site().'#organization'],
                'publisher' => ['@id' => self::site().'#organization'],
                'mainEntityOfPage' => ['@id' => $url.'#webpage'],
                'isAccessibleForFree' => true,
            ]),
            'product' => self::product($page, $url, $name, $description, $image),
            'tour' => self::clean([
                '@type' => 'TouristTrip',
                '@id' => $url.'#trip',
                'name' => $name,
                'description' => $description !== '' ? $description : null,
                'url' => $url,
                'image' => $image,
                'touristType' => $page['tourist_type'] ?? null,
                'provider' => ['@id' => self::site().'#organization'],
                'offers' => self::offer($page, $url),
            ]),
            'hotel' => self::clean([
                '@type' => 'Hotel',
                '@id' => $url.'#hotel',
                'name' => $name,
                'description' => $description !== '' ? $description : null,
                'url' => $url,
                'image' => $image,
                'address' => ! empty($page['address']) ? [
                    '@type' => 'PostalAddress',
                    'streetAddress' => (string) $page['address'],
                    'addressCountry' => 'VN',
                ] : null,
            ]),
            'company' => self::clean([
                '@type' => 'Organization',
                '@id' => $url.'#company',
                'name' => $name,
                'url' => $url,
                'description' => $description !== '' ? $description : null,
                'taxID' => $page['tax_id'] ?? null,
                'image' => $image,
            ]),
            'profile' => self::clean([
                '@type' => 'Person',
                '@id' => $url.'#person',
                'name' => $name,
                'description' => $description !== '' ? $description : null,
                'url' => $url,
                'image' => $image,
            ]),
            'event' => self::event($page, $url, $name, $description, $image),
            'listing', 'collection' => self::itemList($page, $url, $name),
            'software' => self::clean([
                '@type' => 'SoftwareApplication',
                '@id' => $url.'#software',
                'name' => $name,
                'description' => $description !== '' ? $description : null,
                'url' => $url,
                'applicationCategory' => 'BusinessApplication',
                'operatingSystem' => 'Web',
            ]),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $page
     * @return array<string, mixed>|null
     */
    private static function product(array $page, string $url, string $name, string $description, string $image): ?array
    {
        $offer = self::offer($page, $url);

        return self::clean([
            '@type' => 'Product',
            '@id' => $url.'#product',
            'name' => $name,
            'description' => $description !== '' ? $description : null,
            'url' => $url,
            'image' => [$image],
            'sku' => $page['sku'] ?? null,
            'brand' => [
                '@type' => 'Brand',
                'name' => (string) config('schema.name', config('app.name')),
            ],
            'offers' => $offer,
        ]);
    }

    /**
     * @param  array<string, mixed>  $page
     * @return array<string, mixed>|null
     */
    private static function offer(array $page, string $url): ?array
    {
        $price = $page['price'] ?? null;
        if (! is_numeric($price) || (float) $price <= 0) {
            return null;
        }

        return self::clean([
            '@type' => 'Offer',
            'url' => $url,
            'price' => (string) $price,
            'priceCurrency' => (string) ($page['currency'] ?? 'VND'),
            'availability' => 'https://schema.org/InStock',
            'seller' => ['@id' => self::site().'#organization'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $page
     * @return array<string, mixed>|null
     */
    private static function event(array $page, string $url, string $name, string $description, string $image): ?array
    {
        $start = (string) ($page['start_date'] ?? '');
        if ($start === '') {
            return null;
        }

        return self::clean([
            '@type' => (string) config('schema.event_type', 'Event'),
            '@id' => $url.'#event',
            'name' => $name,
            'description' => $description !== '' ? $description : null,
            'url' => $url,
            'image' => $image,
            'startDate' => $start,
            'endDate' => $page['end_date'] ?? null,
            'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
            'eventStatus' => 'https://schema.org/EventScheduled',
            'organizer' => ['@id' => self::site().'#organization'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $page
     */
    public static function itemListScript(array $page): string
    {
        $url = ShareUrl::absolute((string) ($page['url'] ?? '')) ?: ShareUrl::siteRoot();
        $name = ShareMeta::plain((string) ($page['name'] ?? config('schema.name', config('app.name'))));
        $list = self::itemList($page, $url, $name);

        return $list ? JsonLd::script(array_merge(['@context' => 'https://schema.org'], $list)) : '';
    }

    /**
     * @param  array<string, mixed>  $page
     * @return array<string, mixed>|null
     */
    private static function itemList(array $page, string $url, string $name): ?array
    {
        $items = [];
        $position = 1;
        foreach ((array) ($page['items'] ?? []) as $item) {
            $itemUrl = ShareUrl::absolute((string) ($item['url'] ?? ''));
            $itemName = ShareMeta::plain((string) ($item['name'] ?? ''));
            if ($itemUrl === null || $itemName === '') {
                continue;
            }
            $items[] = [
                '@type' => 'ListItem',
                'position' => $position++,
                'url' => $itemUrl,
                'name' => $itemName,
            ];
        }
        if ($items === []) {
            return null;
        }

        return [
            '@type' => 'ItemList',
            '@id' => $url.'#itemlist',
            'name' => $name,
            'itemListElement' => $items,
        ];
    }

    /**
     * @param  mixed  $faqs
     * @return list<array<string, mixed>>
     */
    private static function faqNodes(mixed $faqs): array
    {
        $nodes = [];
        foreach (is_iterable($faqs) ? $faqs : [] as $faq) {
            $question = ShareMeta::plain((string) (is_array($faq) ? ($faq['question'] ?? $faq['title'] ?? '') : ($faq->question ?? $faq->title ?? '')));
            $answer = ShareMeta::plain((string) (is_array($faq) ? ($faq['answer'] ?? $faq['content'] ?? $faq['description'] ?? '') : ($faq->answer ?? $faq->content ?? $faq->description ?? '')));
            if ($question === '' || $answer === '') {
                continue;
            }
            $nodes[] = [
                '@type' => 'Question',
                'name' => $question,
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text' => $answer,
                ],
            ];
        }

        return $nodes;
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    private static function clean(array $node): array
    {
        return array_filter($node, static fn ($value) => $value !== null && $value !== '' && $value !== []);
    }

    private static function site(): string
    {
        return ShareUrl::siteRoot();
    }

    /** @param  list<string>  $keys */
    private static function firstConfig(array $keys): string
    {
        foreach ($keys as $key) {
            $value = config($key);
            if (is_scalar($value) && trim((string) $value) !== '') {
                return trim((string) $value);
            }
        }

        return '';
    }
}
