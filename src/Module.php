<?php

declare(strict_types=1);

namespace Contenir\Seo\Laminas\Mvc;

use Contenir\Preview\PreviewEntry;
use Contenir\Seo\Laminas\Mvc\Inspect\InspectListener;
use Contenir\Seo\Laminas\Mvc\Listener\HideFromSearchListener;
use Laminas\Mvc\MvcEvent;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;

use function is_array;

/**
 * Registers the sitemap and robots.txt routes, the seo() view helper, a
 * listener that sends X-Robots-Tag on a hidden copy of the site, and, on a
 * site that previews with contenir-preview-laminas-mvc, the endpoint the
 * CMS's SEO check posts to.
 *
 * @api
 */
final class Module
{
    /**
     * Whether the site answers the CMS's previews: its `contenir_preview` configuration is there and the preview
     * module has registered the entry that opens a token. A site without them has no SEO check to answer.
     *
     * @throws ContainerExceptionInterface
     *
     * @mago-expect analysis:mixed-assignment The application's config is untyped; it is checked here.
     */
    private static function previews(ContainerInterface $services): bool
    {
        $config = $services->has('config') ? $services->get('config') : null;

        return (
            is_array($config) && null !== ($config['contenir_preview'] ?? null) && $services->has(PreviewEntry::class)
        );
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function getConfig(): array
    {
        return (new ConfigProvider())();
    }

    /**
     * @throws ContainerExceptionInterface
     */
    public function onBootstrap(MvcEvent $event): void
    {
        $application = $event->getApplication();
        $application->getServiceManager()
            ->get(HideFromSearchListener::class)
            ->attach($application->getEventManager());

        $services = $application->getServiceManager();
        if (! self::previews($services)) {
            return;
        }

        $services->get(InspectListener::class)->attach($application->getEventManager());
    }
}
