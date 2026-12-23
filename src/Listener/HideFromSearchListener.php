<?php

declare(strict_types=1);

namespace Contenir\Seo\Laminas\Mvc\Listener;

use Contenir\Resource\Core\Entity\AbstractResourceEntity;
use Contenir\Seo\Robots\RobotsDirective;
use Contenir\Seo\SeoConfig;
use Contenir\Seo\Visibility\Visibility;
use Laminas\EventManager\AbstractListenerAggregate;
use Laminas\EventManager\EventManagerInterface;
use Laminas\Http\Request;
use Laminas\Http\Response;
use Laminas\Mvc\MvcEvent;
use Override;

/**
 * Sends X-Robots-Tag: noindex, nofollow on every response of a copy of the
 * site that is hidden from search engines, pages, files served through the
 * application and errors alike, and noindex, follow on the page of a record
 * marked `visible: false`, which keeps its address but stays out of search
 * results. The record is the one contenir-resource-laminas-mvc's
 * ResourceListener sets on the MvcEvent when it routes the request.
 *
 * @api
 */
final class HideFromSearchListener extends AbstractListenerAggregate
{
    public const string HEADER = 'X-Robots-Tag';

    public function __construct(
        private readonly SeoConfig $config,
    ) {}

    /**
     * Whether the routed record is marked `visible: false`. A record that doesn't say is visible, as the workflow
     * navigation reads it.
     */
    private static function undiscoverable(mixed $resource): bool
    {
        return $resource instanceof AbstractResourceEntity && false === $resource->visible;
    }

    /**
     * @param int $priority
     */
    #[Override]
    public function attach(EventManagerInterface $events, $priority = 1): void
    {
        $this->listeners[] = $events->attach(MvcEvent::EVENT_FINISH, $this->onFinish(...), $priority);
    }

    public function onFinish(MvcEvent $event): void
    {
        $request  = $event->getRequest();
        $response = $event->getResponse();
        if (! $request instanceof Request || ! $response instanceof Response) {
            return;
        }

        $robots = match (true) {
            $this->config->visibility->hides($this->config->site, (string) $request->getUri()->getHost())
                => Visibility::HIDDEN,
            self::undiscoverable($event->getParam(AbstractResourceEntity::class)) => RobotsDirective::NoindexFollow,
            default => null,
        };

        if (null !== $robots) {
            $response->getHeaders()->addHeaderLine(self::HEADER, $robots->value);
        }
    }
}
