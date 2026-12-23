<?php

declare(strict_types=1);

namespace Contenir\Seo\Laminas\Mvc\Tests\Unit\Inspect;

use Contenir\Seo\Laminas\Mvc\Inspect\InspectListener;
use Contenir\Seo\Laminas\Mvc\Tests\TestAsset\HandlerResolver;
use Contenir\Seo\Laminas\Mvc\Tests\TestAsset\Previews;
use Contenir\Seo\Laminas\Mvc\Tests\Trait\InspectsPagesTrait;
use Laminas\EventManager\EventManager;
use Laminas\EventManager\Test\EventListenerIntrospectionTrait;
use Laminas\Http\Request;
use Laminas\Http\Response;
use Laminas\Mvc\MvcEvent;
use Laminas\Stdlib\Response as StdlibResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function array_key_exists;
use function array_keys;
use function iterator_to_array;
use function str_contains;

#[Group('unit')]
final class InspectListenerTest extends TestCase
{
    use EventListenerIntrospectionTrait;
    use InspectsPagesTrait;

    private const string PAGE =
        '<html><head><title>Edited title | Site</title>'
            . '<link rel="canonical" href="https://www.site.test/spa"></head></html>';

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function pathProvider(): array
    {
        return [
            'the record\'s path'      => ['/work/house', '/work/house'],
            'none'                    => [null, InspectListener::ENDPOINT],
            'not text'                => [['/work/house'], InspectListener::ENDPOINT],
            'not from the root'       => ['work/house', InspectListener::ENDPOINT],
            'another host\'s address' => ['//elsewhere.test/house', InspectListener::ENDPOINT],
        ];
    }

    /**
     * @return array<string, array{array<string, string|list<string>>, ?string}>
     */
    public static function robotsHeaderProvider(): array
    {
        return [
            'sent'                => [['X-Robots-Tag' => 'noindex, follow'], 'noindex, follow'],
            'sent more than once' => [['X-Robots-Tag' => ['noindex', 'follow']], 'noindex, follow'],
            'none'                => [[], null],
        ];
    }

    #[Test]
    public function answersWithTheHeadOfTheRecordsPageAsTheSiteRendersIt(): void
    {
        $event  = $this->post(['contenir_preview' => Previews::token()]);
        $answer = $this->finish($event, self::PAGE, 404);
        $page   = $event->getResponse();

        static::assertSame(
            [200, 'application/json', 'no-store', 'noindex', 404, 'Edited title | Site', 'https://www.site.test/spa'],
            [
                $page?->getStatusCode(),
                $page?->getHeaders()->get('Content-Type')?->getFieldValue(),
                $page?->getHeaders()->get('Cache-Control')?->getFieldValue(),
                $page?->getHeaders()->get('X-Robots-Tag')?->getFieldValue(),
                $answer['status'],
                $answer['title'],
                $answer['canonical'],
            ],
        );
    }

    /**
     * @param array<string, string|list<string>> $headers
     */
    #[Test]
    #[DataProvider('robotsHeaderProvider')]
    public function answersWithTheRobotsHeaderThePageIsSentWith(array $headers, ?string $expected): void
    {
        $event = $this->post(['contenir_preview' => Previews::token()]);

        static::assertSame($expected, $this->finish($event, '<html></html>', 200, $headers)['robotsHeader']);
    }

    #[Test]
    public function aPathTheSiteResolvesForTheRecordWinsOverThePostedOne(): void
    {
        $event = $this->post([
            'contenir_preview'          => Previews::token(),
            InspectListener::PATH_FIELD => '/work/house',
        ]);

        static::assertSame('/spa', $event->getRequest()->getUri()->getPath());
    }

    #[Test]
    public function aRequestWithoutATokenIsRefused(): void
    {
        $event = $this->post(['contenir_preview' => ['not', 'text']]);

        static::assertSame([400, 'No preview was sent.'], [
            $event->getResponse()?->getStatusCode(),
            $this->answer($event)['error'],
        ]);
    }

    #[Test]
    public function aTokenTheSiteRefusesIsAnsweredWithTheRefusalAndNothingIsRendered(): void
    {
        $event = $this->post(['contenir_preview' => 'not-a-token']);

        static::assertSame(
            [400, true, []],
            [
                $event->getResponse()?->getStatusCode(),
                array_key_exists('error', $this->answer($event)),
                $this->cacheDisabled,
            ],
        );
    }

    #[Test]
    public function leavesAResponseThatIsNotHttpAsItIs(): void
    {
        $event    = $this->post(['contenir_preview' => Previews::token()]);
        $response = new StdlibResponse();
        $event->setName(MvcEvent::EVENT_FINISH);
        $event->setResponse($response);
        $this->events->triggerEvent($event);

        static::assertSame($response, $event->getResponse());
    }

    #[Test]
    public function leavesThePageAloneWhenNoInspectionWasOpened(): void
    {
        $listener = $this->listener();
        $event    = $this->post(['contenir_preview' => Previews::token()]);
        $event->setParam('contenir_seo_inspecting', null);
        $page = new Response();
        $page->setContent(self::PAGE);
        $event->setResponse($page);

        $listener->onFinish($event);

        static::assertSame($page, $event->getResponse());
    }

    #[Test]
    public function leavesThePageOfAnotherRequestAsItIs(): void
    {
        $event = $this->post([], '/about');
        $page  = new Response();
        $page->setContent(self::PAGE);
        $event->setName(MvcEvent::EVENT_FINISH);
        $event->setResponse($page);
        $this->events->triggerEvent($event);

        static::assertSame($page, $event->getResponse());
    }

    #[Test]
    public function listensBeforeTheRouterAndAfterEveryOtherFinishListener(): void
    {
        $events = new EventManager();
        $this->listener()->attach($events);

        static::assertSame(
            [
                MvcEvent::EVENT_ROUTE  => [InspectListener::ROUTE_PRIORITY],
                MvcEvent::EVENT_FINISH => [InspectListener::FINISH_PRIORITY],
            ],
            [
                MvcEvent::EVENT_ROUTE  => array_keys(iterator_to_array($this->getListenersForEvent(
                    MvcEvent::EVENT_ROUTE,
                    $events,
                    true,
                ))),
                MvcEvent::EVENT_FINISH => array_keys(iterator_to_array($this->getListenersForEvent(
                    MvcEvent::EVENT_FINISH,
                    $events,
                    true,
                ))),
            ],
        );
    }

    #[Test]
    public function otherRequestsPassThrough(): void
    {
        $event = $this->post(['contenir_preview' => Previews::token()], '/about');

        static::assertSame(['/about', null, []], [
            $event->getRequest()->getUri()->getPath(),
            $event->getResponse(),
            $this->cacheDisabled,
        ]);
    }

    #[Test]
    public function rendersAHandlerPageBelowTheApplicationsSubdirectoryAtThePathTheCmsPosted(): void
    {
        $event = $this->post(
            ['contenir_preview' => Previews::token(Previews::RESOURCE), InspectListener::PATH_FIELD => '/work/house'],
            base: '/site',
        );
        $request = $event->getRequest();
        self::assertInstanceOf(Request::class, $request);

        static::assertSame(
            ['/site/work/house', 'contenir-preview'],
            [$request->getUri()->getPath(), $this->routes->match($request)?->getMatchedRouteName()],
        );
    }

    #[Test]
    #[DataProvider('pathProvider')]
    public function rendersAPageDispatchedWithoutRoutingAtThePathTheCmsPosted(mixed $path, string $expected): void
    {
        $event = $this->post([
            'contenir_preview'          => Previews::token(Previews::RESOURCE),
            InspectListener::PATH_FIELD => $path,
        ]);

        $request = $event->getRequest();
        self::assertInstanceOf(Request::class, $request);

        static::assertSame(
            [$expected, 'contenir-preview', ['action' => 'index', 'controller' => HandlerResolver::CONTROLLER]],
            [
                $request->getUri()->getPath(),
                $this->routes->match($request)?->getMatchedRouteName(),
                [
                    'action'     => $this->routes->match($request)?->getParam('action'),
                    'controller' => $this->routes->match($request)?->getParam('controller'),
                ],
            ],
        );
    }

    #[Test]
    public function rendersTheRecordsPageAsAPreviewDoes(): void
    {
        $event   = $this->post(['contenir_preview' => Previews::token()]);
        $request = $event->getRequest();
        self::assertInstanceOf(Request::class, $request);

        static::assertSame(
            ['GET', '/spa', 'no-cache, no-store', [], ['pagecache.disable']],
            [
                $request->getMethod(),
                $request->getUri()->getPath(),
                $request->getHeaders()->get('Cache-Control')?->getFieldValue(),
                $request->getPost()->toArray(),
                $this->cacheDisabled,
            ],
        );
    }

    #[Test]
    public function rendersTheRecordsPageBelowTheApplicationsSubdirectory(): void
    {
        $event = $this->post(['contenir_preview' => Previews::token()], base: '/site');

        static::assertSame('/site/spa', $event->getRequest()->getUri()->getPath());
    }

    #[Test]
    public function replacesWhatTheRequestSaidAboutCachingAndKeepsItsOtherHeaders(): void
    {
        $event = $this->post(
            ['contenir_preview' => Previews::token()],
            headers: ['Accept' => 'application/json', 'Cache-Control' => 'max-age=600'],
        );
        $request = $event->getRequest();
        self::assertInstanceOf(Request::class, $request);

        static::assertSame(
            ['no-cache, no-store', 'application/json'],
            [
                $request->getHeaders()->get('Cache-Control')?->getFieldValue(),
                $request->getHeaders()->get('Accept')?->getFieldValue(),
            ],
        );
    }

    #[Test]
    public function routesWhenCalledDirectly(): void
    {
        $event = $this->post([], '/about');

        static::assertNull($this->listener()->onRoute($event));
    }

    #[Test]
    public function writesAddressesAndTextWithoutEscapingThem(): void
    {
        $event = $this->post(['contenir_preview' => Previews::token()]);
        $this->finish(
            $event,
            '<html><head><title>Café</title><link rel="canonical" href="https://www.site.test/spa"></head></html>',
        );
        $json = (string) $event->getResponse()?->getContent();

        static::assertSame([true, true], [
            str_contains($json, '"https://www.site.test/spa"'),
            str_contains($json, '"Café"'),
        ]);
    }
}
