<?php

declare(strict_types=1);

namespace Contenir\Seo\Laminas\Mvc\Sitemap;

use Contenir\Db\Model\Exception\ExceptionInterface as DbModelException;
use Contenir\Resource\Core\Entity\AbstractResourceEntity;
use Contenir\Resource\Core\Metadata\PageMetadataBuilder;
use Contenir\Resource\Core\ResourceManagerInterface;
use Contenir\Seo\Sitemap\Page;
use Laminas\Http\Request;
use Laminas\Router\RouteInterface;

use function is_array;
use function is_int;
use function is_string;
use function parse_url;

use const PHP_URL_HOST;
use const PHP_URL_PATH;

/**
 * A sitemap page's image: the share image the site gives the page's record, as its own head does, through its page
 * metadata builder.
 *
 * A navigation page does not carry its record, so the page's address is matched against the site's routes: the record
 * is the one the matching workflow route carries, as contenir-resource-laminas-mvc's ResourceListener reads it. A
 * page at another host, one no route matches, one whose route has no record, and a record that isn't published have no
 * image.
 *
 * @internal
 */
final readonly class PageImages
{
    /** The route parameter holding the record's keys, as the workflow routes of contenir-workflow-laminas-mvc name it. */
    public const string ROUTE_PARAMETER = 'resource_id';

    /**
     * @param string $origin The site's address, such as "https://www.example.com", which a share image
     *                       given as a path on the site is at
     */
    public function __construct(
        private ResourceManagerInterface $resources,
        private PageMetadataBuilder $metadata,
        private RouteInterface $router,
        private string $origin,
    ) {}

    /**
     * $page with its record's share image, or as it is without one.
     *
     * @throws DbModelException When the record cannot be read.
     */
    public function add(Page $page): Page
    {
        $image = $this->imageOf($page->url);

        return (
            null === $image
                ? $page
                : new Page($page->url, $page->modified, [$image], $page->robots, $page->workflow)
        );
    }

    /**
     * @throws DbModelException When the record cannot be read.
     */
    private function imageOf(string $url): ?string
    {
        $path = parse_url($url, PHP_URL_PATH);
        if (! is_string($path) || null !== parse_url($url, PHP_URL_HOST)) {
            return null;
        }

        $request = new Request();
        $request->setUri($path);
        /** @var mixed $keys */
        $keys = $this->router->match($request)?->getParam(self::ROUTE_PARAMETER);
        /** @var mixed $id */
        $id       = is_array($keys) ? $keys[AbstractResourceEntity::PRIMARY_KEY] ?? null : null;
        $resource = is_int($id) || is_string($id) ? $this->resources->findActive($id) : null;

        return null === $resource ? null : $this->metadata->build($resource, $this->origin)->image;
    }
}
