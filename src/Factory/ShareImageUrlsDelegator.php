<?php

declare(strict_types=1);

namespace Contenir\Seo\Laminas\Mvc\Factory;

use Contenir\Asset\Laminas\Mvc\Service\AssetUrlBuilder;
use Contenir\Resource\Core\Metadata\ImageUrlResolverInterface;
use Contenir\Seo\Laminas\Mvc\Share\ShareImageUrls;
use Contenir\Seo\SeoConfig;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;

/**
 * Wraps the site's image URLs with its share variant, when its storage config
 * declares one, while its records switch is on. A site that doesn't, or has it off, keeps
 * its original images.
 *
 * @internal
 */
final class ShareImageUrlsDelegator
{
    /**
     * @param callable(): ImageUrlResolverInterface $callback
     *
     * @throws ContainerExceptionInterface When a service can't be built.
     *
     * @mago-expect analysis:unused-parameter The container passes every delegator the service's name.
     */
    public function __invoke(ContainerInterface $container, string $name, callable $callback): ImageUrlResolverInterface
    {
        $inner   = $callback();
        $variant = Services::get($container, SeoConfig::class, SeoConfig::class)->records
            ? ShareVariant::of($container)
            : null;

        return null === $variant
            ? $inner
            : new ShareImageUrls(
                $inner,
                Services::get($container, AssetUrlBuilder::class, AssetUrlBuilder::class),
                $variant->name,
            );
    }
}
