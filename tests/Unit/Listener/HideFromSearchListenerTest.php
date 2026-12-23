<?php

declare(strict_types=1);

namespace Contenir\Seo\Laminas\Mvc\Tests\Unit\Listener;

use Contenir\Resource\Core\Entity\AbstractResourceEntity;
use Contenir\Seo\Laminas\Mvc\Listener\HideFromSearchListener;
use Contenir\Seo\Laminas\Mvc\Tests\TestAsset\ImagedProject;
use Contenir\Seo\SeoConfig;
use Contenir\Seo\SiteUrl;
use Contenir\Seo\Visibility\Visibility;
use Laminas\EventManager\EventManager;
use Laminas\EventManager\Test\EventListenerIntrospectionTrait;
use Laminas\Http\Header\HeaderInterface;
use Laminas\Http\Request;
use Laminas\Http\Response;
use Laminas\Mvc\MvcEvent;
use Laminas\Stdlib\Request as StdlibRequest;
use Laminas\Stdlib\Response as StdlibResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function array_filter;
use function array_keys;
use function array_map;
use function array_values;
use function iterator_to_array;

#[Group('unit')]
final class HideFromSearchListenerTest extends TestCase
{
    use EventListenerIntrospectionTrait;

    /**
     * @return array<string, array{mixed}>
     */
    public static function discoverablePages(): array
    {
        return [
            'a record marked visible'          => [self::record(true)],
            'a record that does not say'       => [self::record(null)],
            'a routed value that is no record' => ['page'],
            'no routed record'                 => [null],
        ];
    }

    private static function finish(string $url, ?Request $request = null, mixed $routed = null): Response
    {
        $events = new EventManager();
        (new HideFromSearchListener(new SeoConfig(
            site: new SiteUrl('https://www.example.com'),
            visibility: Visibility::Automatic,
        )))->attach($events);

        $request ??= new Request();
        $request->setUri($url);
        $response = new Response();
        $event    = new MvcEvent(MvcEvent::EVENT_FINISH);
        $event->setRequest($request)->setResponse($response)->setParam(AbstractResourceEntity::class, $routed);
        $events->triggerEvent($event);

        return $response;
    }

    private static function record(?bool $visible): ImagedProject
    {
        $record          = new ImagedProject();
        $record->visible = $visible;

        return $record;
    }

    /**
     * @return list<string>
     */
    private static function robots(Response $response): array
    {
        return array_map(
            static fn(HeaderInterface $header): string => $header->getFieldValue(),
            array_values(array_filter(
                iterator_to_array($response->getHeaders()),
                static fn(HeaderInterface $header): bool => 'X-Robots-Tag' === $header->getFieldName(),
            )),
        );
    }

    #[Test]
    public function hidesACopyThatIsNotAtTheSiteUrl(): void
    {
        $header = self::finish('https://staging.example.com/about')->getHeaders()->get('X-Robots-Tag');

        static::assertSame('noindex, nofollow', $header instanceof HeaderInterface ? $header->getFieldValue() : null);
    }

    #[Test]
    public function hidesWhenCalledDirectly(): void
    {
        $request = new Request();
        $request->setUri('https://staging.example.com/');
        $response = new Response();
        $event    = new MvcEvent(MvcEvent::EVENT_FINISH);
        $event->setRequest($request)->setResponse($response);

        (new HideFromSearchListener(new SeoConfig(visibility: Visibility::Hide)))->onFinish($event);

        static::assertTrue($response->getHeaders()->has('X-Robots-Tag'));
    }

    #[Test]
    public function ignoresARequestThatIsNotHttp(): void
    {
        $events = new EventManager();
        (new HideFromSearchListener(new SeoConfig(visibility: Visibility::Hide)))->attach($events);
        $response = new Response();
        $event    = new MvcEvent(MvcEvent::EVENT_FINISH);
        $event->setRequest(new StdlibRequest())->setResponse($response);
        $events->triggerEvent($event);

        static::assertFalse($response->getHeaders()->has('X-Robots-Tag'));
    }

    #[Test]
    public function ignoresAResponseThatIsNotHttp(): void
    {
        $events = new EventManager();
        (new HideFromSearchListener(new SeoConfig(visibility: Visibility::Hide)))->attach($events);
        $response = new StdlibResponse();
        $event    = new MvcEvent(MvcEvent::EVENT_FINISH);
        $event->setRequest(new Request())->setResponse($response);
        $events->triggerEvent($event);

        static::assertSame([], $response->getMetadata());
    }

    #[Test]
    public function keepsAnUndiscoverablePageOutOfSearchResultsAlone(): void
    {
        static::assertSame(
            ['noindex, follow'],
            self::robots(self::finish('https://www.example.com/hidden', routed: self::record(false))),
        );
    }

    #[Test]
    #[DataProvider('discoverablePages')]
    public function leavesADiscoverablePageAlone(mixed $routed): void
    {
        static::assertSame([], self::robots(self::finish('https://www.example.com/about', routed: $routed)));
    }

    #[Test]
    public function leavesTheLiveSiteAlone(): void
    {
        static::assertFalse(self::finish('https://www.example.com/about')->getHeaders()->has('X-Robots-Tag'));
    }

    #[Test]
    public function listensWhenTheResponseIsFinishedAtTheDefaultPriority(): void
    {
        $events = new EventManager();
        (new HideFromSearchListener(new SeoConfig()))->attach($events);

        static::assertSame(
            [1],
            array_keys(iterator_to_array($this->getListenersForEvent(
                MvcEvent::EVENT_FINISH,
                $events,
                withPriority: true,
            ))),
        );
    }

    #[Test]
    public function saysNothingMoreOfAnUndiscoverablePageOnAHiddenCopy(): void
    {
        static::assertSame(
            ['noindex, nofollow'],
            self::robots(self::finish('https://staging.example.com/hidden', routed: self::record(false))),
        );
    }
}
