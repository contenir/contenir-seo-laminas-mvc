<?php

declare(strict_types=1);

namespace Contenir\Seo\Laminas\Mvc\Inspect;

use Contenir\Preview\InvalidPreview;
use Contenir\Preview\Laminas\Mvc\PreviewListener;
use Contenir\Preview\Laminas\Mvc\TargetMatcher;
use Contenir\Preview\PreviewEntry;
use Contenir\Seo\Inspect\InspectAnswer;
use Laminas\EventManager\AbstractListenerAggregate;
use Laminas\EventManager\EventManagerInterface;
use Laminas\Http\Header\HeaderInterface;
use Laminas\Http\Headers;
use Laminas\Http\PhpEnvironment\Request as EnvironmentRequest;
use Laminas\Http\Request;
use Laminas\Http\Response;
use Laminas\Mvc\MvcEvent;
use Laminas\Stdlib\Parameters;
use Override;

use function is_string;
use function str_starts_with;
use function strcasecmp;

/**
 * What search engines and sharing sites would see of a record's page, as the site itself renders it: the CMS
 * posts a preview token, signed as a preview's is, to /api/seo/inspect, and the site renders the record's page with
 * the token's values exactly as a preview does, then answers with the page's head as JSON in place of the page. A
 * token the site refuses is answered with the refusal's status and reason.
 *
 * A page the site dispatches without routing, as a workflow page's preview is, would otherwise render at the
 * endpoint's address and give that as its canonical, share URL and breadcrumbs. The CMS posts the record's public
 * path as `path`, and the page is rendered there; a route or path the site resolves for the record itself takes its
 * place.
 *
 * It runs before the router, as a preview does, and answers last, after every other listener has set the headers
 * the page is sent with, so the answer's `robotsHeader` is the page's own.
 *
 * @api
 */
final class InspectListener extends AbstractListenerAggregate
{
    public const string ENDPOINT = '/api/seo/inspect';

    public const string PATH_FIELD = 'path';

    /** Runs before the router (RouteListener listens at 1), as the preview listener does */
    public const int ROUTE_PRIORITY = 100;

    /** Runs after every listener that sets a header on the page: the hidden copy's, a preview's, a site's */
    public const int FINISH_PRIORITY = -1000;

    /** The MvcEvent parameter that says this request is an inspection */
    private const string INSPECTING = 'contenir_seo_inspecting';

    public function __construct(
        private readonly PreviewEntry $entry,
        private readonly TargetMatcher $matcher,
    ) {}

    private static function baseUrl(Request $request): string
    {
        return $request instanceof EnvironmentRequest ? $request->getBaseUrl() : '';
    }

    /**
     * The record's public path the CMS posted, or the endpoint's when it posted none: a path on this site only,
     * never another host's address.
     */
    private static function path(Request $request): string
    {
        /** @var mixed $path */
        $path = $request->getPost(self::PATH_FIELD);

        return is_string($path) && str_starts_with($path, '/') && ! str_starts_with($path, '//')
            ? $path
            : self::ENDPOINT;
    }

    /**
     * @param int $priority
     */
    #[Override]
    public function attach(EventManagerInterface $events, $priority = self::ROUTE_PRIORITY): void
    {
        $this->listeners[] = $events->attach(MvcEvent::EVENT_ROUTE, $this->onRoute(...), $priority);
        $this->listeners[] = $events->attach(MvcEvent::EVENT_FINISH, $this->onFinish(...), self::FINISH_PRIORITY);
    }

    public function onFinish(MvcEvent $event): void
    {
        $page = $event->getResponse();
        if (true !== $event->getParam(self::INSPECTING) || ! $page instanceof Response) {
            return;
        }

        $event->setResponse(InspectResponse::json(200, InspectAnswer::of(
            $page->getStatusCode(),
            InspectResponse::robotsHeader($page),
            (string) $page->getContent(),
        )));
    }

    public function onRoute(MvcEvent $event): ?Response
    {
        $request = $event->getRequest();
        if (
            ! $request instanceof Request
            || $request->getUri()->getPath() !== self::baseUrl($request) . self::ENDPOINT
        ) {
            return null;
        }

        try {
            $this->open($event, $request);
        } catch (InvalidPreview $refusal) {
            $response = InspectResponse::json($refusal->status, ['error' => $refusal->getMessage()]);
            $event->setResponse($response);

            return $response;
        }

        $this->withoutCaching($request);
        $event->setParam(self::INSPECTING, true);
        $event->getApplication()->getEventManager()->trigger(PreviewListener::CACHE_DISABLE_EVENT);

        return null;
    }

    /**
     * Opens the posted token, and makes the request a visit to the record's page, as a preview does.
     *
     * @throws InvalidPreview When the token is refused, or the site has no page for the record
     */
    private function open(MvcEvent $event, Request $request): void
    {
        /** @var mixed $token */
        $token  = $request->getPost(PreviewEntry::FIELD);
        $target = $this->entry->open($request->getMethod(), is_string($token) ? $token : null);
        $path   = self::path($request);

        $request->setMethod(Request::METHOD_GET);
        $request->setPost(new Parameters());
        $request->getUri()->setPath(self::baseUrl($request) . $path);
        $this->matcher->prepare($target, $event->getRouter(), $request);
    }

    /**
     * The request carries the HTTP way of saying neither serve nor store this, as a preview's does, so a page cache
     * that keys on a GET to a path stands aside rather than serving or storing the answer.
     */
    private function withoutCaching(Request $request): void
    {
        /** @var Headers $headers Without a name, a request's headers are all of them. */
        $headers = $request->getHeaders();
        $stale   = [];
        /** @var mixed $header */
        foreach ($headers as $header) {
            if (! $header instanceof HeaderInterface || 0 !== strcasecmp($header->getFieldName(), 'Cache-Control')) {
                continue;
            }
            $stale[] = $header;
        }

        foreach ($stale as $header) {
            $headers->removeHeader($header);
        }

        $headers->addHeaderLine('Cache-Control', PreviewListener::REQUEST_CACHE_CONTROL);
    }
}
