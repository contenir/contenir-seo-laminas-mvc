<?php

declare(strict_types=1);

namespace Contenir\Seo\Laminas\Mvc\Sitemap;

use Contenir\Db\Model\Exception\ExceptionInterface as DbModelException;
use Contenir\Seo\Laminas\Mvc\SitemapSourceInterface;
use Contenir\Seo\Sitemap\Page;
use DateTimeInterface;
use Laminas\Navigation\AbstractContainer;
use Laminas\Navigation\Page\AbstractPage;
use Override;
use RecursiveIteratorIterator;

use function array_filter;
use function array_values;
use function date_create_immutable;
use function is_array;
use function is_string;
use function parse_url;

use const PHP_URL_HOST;
use const PHP_URL_PATH;

/**
 * Every page of a navigation container, hidden from the menu or not, as
 * sitemap pages. Each page's own properties add to it:
 *
 * - lastmod: when its record last changed (a date string or DateTimeInterface);
 * - images: its image URLs or paths (a list, or one string), which its record's share image replaces where the site
 *   gives the sitemap its records (see PageImages);
 * - robots: its robots value, such as "noindex";
 * - workflow: its workflow (page, news, redirect…), which a site can leave out.
 *
 * @api
 */
final readonly class NavigationPages implements SitemapSourceInterface
{
    /**
     * @param AbstractContainer<AbstractPage> $navigation
     */
    public function __construct(
        private AbstractContainer $navigation,
        private ?PageImages $images = null,
    ) {}

    /**
     * @return list<string>
     *
     * @mago-expect analysis:mixed-assignment Page properties are untyped; each is checked here.
     */
    private static function images(mixed $images): array
    {
        $images = is_string($images) ? [$images] : $images;

        return is_array($images) ? array_values(array_filter($images, is_string(...))) : [];
    }

    private static function modified(mixed $value): ?DateTimeInterface
    {
        if ($value instanceof DateTimeInterface) {
            return $value;
        }

        if (! is_string($value) || '' === $value) {
            return null;
        }

        $date = date_create_immutable($value);

        return false === $date ? null : $date;
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && '' !== $value ? $value : null;
    }

    /**
     * The pages' labels by the path of their own address, as the site's navigation names them, for a breadcrumb
     * trail. A page with no label, or at another host, is left out, and the first label of a path is kept.
     *
     * @return array<string, string>
     */
    public function names(): array
    {
        $names = [];
        foreach (new RecursiveIteratorIterator($this->navigation, RecursiveIteratorIterator::SELF_FIRST) as $page) {
            $href  = (string) $page->getHref();
            $path  = parse_url($href, PHP_URL_PATH);
            $label = self::text($page->getLabel());
            if (null === $label || null !== parse_url($href, PHP_URL_HOST) || ! is_string($path) || '' === $path) {
                continue;
            }

            $names[$path] ??= $label;
        }

        return $names;
    }

    /**
     * @return list<Page>
     *
     * @throws DbModelException When a page's record cannot be read.
     */
    #[Override]
    public function pages(): array
    {
        $pages = [];
        foreach (new RecursiveIteratorIterator($this->navigation, RecursiveIteratorIterator::SELF_FIRST) as $page) {
            $listed = new Page(
                (string) $page->getHref(),
                self::modified($page->get('lastmod')),
                self::images($page->get('images')),
                self::text($page->get('robots')),
                self::text($page->get('workflow')),
            );

            $pages[] = $this->images?->add($listed) ?? $listed;
        }

        return $pages;
    }
}
