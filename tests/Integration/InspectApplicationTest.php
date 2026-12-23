<?php

declare(strict_types=1);

namespace Contenir\Seo\Laminas\Mvc\Tests\Integration;

use Contenir\Preview\Laminas\Mvc\PreviewListener;
use Contenir\Preview\Laminas\Mvc\TargetMatcher;
use Contenir\Preview\PreviewContext;
use Contenir\Preview\PreviewEntry;
use Contenir\Preview\PreviewResponse;
use Contenir\Seo\Laminas\Mvc\Inspect\InspectListener;
use Contenir\Seo\Laminas\Mvc\Module;
use Contenir\Seo\Laminas\Mvc\Tests\TestAsset\HandlerResolver;
use Contenir\Seo\Laminas\Mvc\Tests\TestAsset\NoListener;
use Contenir\Seo\Laminas\Mvc\Tests\TestAsset\Previews;
use Contenir\Seo\SeoConfig;
use Laminas\EventManager\EventManager;
use Laminas\Http\Request;
use Laminas\Http\Response;
use Laminas\Mvc\Application;
use Laminas\Mvc\MvcEvent;
use Laminas\Router\Http\TreeRouteStack;
use Laminas\ServiceManager\ServiceManager;
use Laminas\Stdlib\Parameters;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function json_decode;
use function sprintf;

/**
 * The module in a bootstrapped laminas-mvc application: the SEO check's endpoint is there on a site that previews,
 * and a page the site dispatches without routing is rendered at the record's own address.
 */
#[Group('integration')]
#[Group('handler')]
final class InspectApplicationTest extends TestCase
{
    private const string PAGE = '<html><head><title>Spa rituals</title><link rel="canonical" href="https://www.site.test%s"></head></html>';

    /**
     * @param array<string, mixed> $config
     */
    /**
     * @param array<string, mixed> $config
     * @param array<string, object> $extra The services the site registers besides the module's
     */
    private static function application(array $config, array $extra): Application
    {
        $request = new Request();
        $request->setUri('https://www.site.test' . InspectListener::ENDPOINT);
        $request->setMethod(Request::METHOD_POST);
        $request->setPost(new Parameters([
            'contenir_preview' => Previews::token(Previews::RESOURCE),
            'path'             => '/work/house',
        ]));

        /** @var array{service_manager: array<string, mixed>} $module */
        $module   = (new Module())->getConfig();
        $services = new ServiceManager($module['service_manager']);
        $services->setService('config', $config);
        $services->setService(SeoConfig::class, new SeoConfig());
        $services->setService('Router', new TreeRouteStack());
        foreach ($extra as $name => $service) {
            $services->setService($name, $service);
        }
        foreach ([
            'RouteListener',
            'DispatchListener',
            'HttpMethodListener',
            'ViewManager',
            'SendResponseListener',
            'MiddlewareListener',
        ] as $name) {
            $services->setService($name, new NoListener());
        }

        $application = new Application($services, new EventManager(), $request, new Response());
        $services->setService('Application', $application);
        $application->bootstrap();
        (new Module())->onBootstrap($application->getMvcEvent());

        return $application;
    }

    /**
     * Runs the request as laminas-mvc does: routing, then a dispatch that renders the page the router matched, then
     * finish. The page writes the address it sees as its canonical.
     */
    private static function render(Application $application): Response
    {
        $events = $application->getEventManager();
        $event  = $application->getMvcEvent();
        $events->attach(MvcEvent::EVENT_DISPATCH, static function (MvcEvent $event): void {
            $request  = $event->getRequest();
            $response = new Response();
            $response->setContent(sprintf(
                self::PAGE,
                $request instanceof Request ? $request->getUri()->getPath() : '',
            ));
            $event->setResponse($response);
        });

        $event->setName(MvcEvent::EVENT_ROUTE);
        $routed = $events->triggerEventUntil(static fn(mixed $result): bool => $result instanceof Response, $event);
        if (! $routed->stopped()) {
            $event->setName(MvcEvent::EVENT_DISPATCH);
            $events->triggerEvent($event);
        }

        $event->setName(MvcEvent::EVENT_FINISH);
        $events->triggerEvent($event);

        $response = $event->getResponse();
        self::assertInstanceOf(Response::class, $response);

        return $response;
    }

    #[Test]
    public function aSiteThatDoesNotPreviewHasNoCheckToAnswer(): void
    {
        $application = self::application([], [PreviewEntry::class => Previews::entry()]);

        static::assertSame(
            [
                InspectListener::ENDPOINT,
                '<html><head><title>Spa rituals</title><link rel="canonical" href="https://www.site.test/api/seo/inspect"></head></html>',
            ],
            [
                $application->getRequest()->getUri()->getPath(),
                self::render($application)->getContent(),
            ],
        );
    }

    #[Test]
    public function aSiteWhosePreviewModuleIsMissingHasNoCheckToAnswer(): void
    {
        $application = self::application(['contenir_preview' => ['issuer' => 'https://admin.site.test']], []);

        static::assertStringContainsString(
            'href="https://www.site.test/api/seo/inspect"',
            self::render($application)->getContent(),
        );
    }

    #[Test]
    public function hasTheHandlerDispatchedWhereThePageWasRendered(): void
    {
        $application = self::application(['contenir_preview' => ['issuer' => 'https://admin.site.test']], [
            PreviewEntry::class => Previews::entry(),
        ]);
        self::render($application);

        static::assertSame(
            [HandlerResolver::CONTROLLER, '/work/house'],
            [
                $application->getMvcEvent()->getRouter()?->match($application->getRequest())?->getParam('controller'),
                $application->getRequest()->getUri()->getPath(),
            ],
        );
    }

    #[Test]
    public function rendersAHandlerPageAtTheRecordsPathAndAnswersWithItsHead(): void
    {
        $application = self::application(['contenir_preview' => ['issuer' => 'https://admin.site.test']], [
            PreviewEntry::class => Previews::entry(),
        ]);

        /** @var array<string, mixed> $answer */
        $answer = json_decode(self::render($application)->getContent(), associative: true);

        static::assertSame(
            [200, 'Spa rituals', 'https://www.site.test/work/house'],
            [$answer['status'], $answer['title'], $answer['canonical']],
        );
    }

    #[Test]
    public function theSitesOwnPreviewListenerLeavesTheCheckedPageAsItIs(): void
    {
        $context = new PreviewContext();
        $entry   = Previews::entry($context);
        $config  = ['contenir_preview' => ['issuer' => 'https://admin.site.test']];

        $application = self::application($config, [PreviewEntry::class => $entry]);
        (new PreviewListener($entry, new TargetMatcher(), $context, new PreviewResponse(Previews::config()), true))
            ->attach($application->getEventManager());
        /** @var array<string, mixed> $answer */
        $answer = json_decode(self::render($application)->getContent(), associative: true);

        static::assertSame([null, 200], [$answer['robotsHeader'], $answer['status']]);
    }
}
