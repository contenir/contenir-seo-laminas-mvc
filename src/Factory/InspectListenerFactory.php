<?php

declare(strict_types=1);

namespace Contenir\Seo\Laminas\Mvc\Factory;

use Contenir\Preview\Laminas\Mvc\TargetMatcher;
use Contenir\Preview\PreviewEntry;
use Contenir\Seo\Laminas\Mvc\Inspect\InspectListener;
use Laminas\ServiceManager\Exception\ServiceNotCreatedException;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;

/**
 * Builds the SEO check's listener on the site's preview entry, which opens the CMS's signed token.
 *
 * @api
 */
final class InspectListenerFactory
{
    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws ServiceNotCreatedException when the preview entry has another type.
     */
    public function __invoke(ContainerInterface $container): InspectListener
    {
        return new InspectListener(
            Services::get($container, PreviewEntry::class, PreviewEntry::class),
            new TargetMatcher(),
        );
    }
}
