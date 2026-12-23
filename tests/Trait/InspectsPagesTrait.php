<?php

declare(strict_types=1);

namespace Contenir\Seo\Laminas\Mvc\Tests\Trait;

use Contenir\Preview\Laminas\Mvc\TargetMatcher;
use Contenir\Seo\Laminas\Mvc\Inspect\InspectListener;
use Contenir\Seo\Laminas\Mvc\Tests\TestAsset\Previews;
use Laminas\EventManager\EventManager;
use Laminas\Http\PhpEnvironment\Request as EnvironmentRequest;
use Laminas\Http\Request;
use Laminas\Http\Response;
use Laminas\Mvc\Application;
use Laminas\Mvc\MvcEvent;
use Laminas\Router\Http\Literal;
use Laminas\Router\Http\TreeRouteStack;
use Laminas\ServiceManager\ServiceManager;
use Laminas\Stdlib\Parameters;

use function json_decode;

/**
 * An application's events with the SEO check's listener on them: the CMS's post run through the route event, the
 * page the site renders handed to the finish event, and the answer read back.
 */
trait InspectsPagesTrait
{
    /** @var list<string> */
    private array $cacheDisabled = [];

    private EventManager $events;

    private TreeRouteStack $routes;

    /**
     * @return array<string, mixed>
     */
    private function answer(MvcEvent $event): array
    {
        $response = $event->getResponse();
        self::assertInstanceOf(Response::class, $response);

        /** @var array<string, mixed> */
        return json_decode($response->getContent(), associative: true);
    }

    private function application(): Application
    {
        $application = new Application(new ServiceManager(), new EventManager(), new Request(), new Response());
        $application->getEventManager()->attach(
            'pagecache.disable',
            function (): void {
                $this->cacheDisabled[] = 'pagecache.disable';
            },
        );

        return $application;
    }

    /**
     * The page the site rendered, handed to the finish event, and the answer the listener gives in its place.
     *
     * @param array<string, string|list<string>> $headers
     *
     * @return array<string, mixed>
     */
    private function finish(MvcEvent $event, string $html, int $status = 200, array $headers = []): array
    {
        $page = new Response();
        $page->setStatusCode($status);
        $page->setContent($html);
        foreach ($headers as $name => $values) {
            foreach ((array) $values as $value) {
                $page->getHeaders()->addHeaderLine($name, $value);
            }
        }

        $event->setName(MvcEvent::EVENT_FINISH);
        $event->setResponse($page);
        $this->events->triggerEvent($event);

        return $this->answer($event);
    }

    private function listener(): InspectListener
    {
        return new InspectListener(Previews::entry(), new TargetMatcher());
    }

    /**
     * The CMS's post to the endpoint, run through the route event.
     *
     * @param array<string, mixed>  $post
     * @param array<string, string> $headers What the CMS's request carried, besides the token
     */
    private function post(
        array $post,
        string $path = InspectListener::ENDPOINT,
        string $base = '',
        array $headers = [],
    ): MvcEvent {
        $request = '' === $base ? new Request() : new EnvironmentRequest();
        if ($request instanceof EnvironmentRequest) {
            $request->setBaseUrl($base);
        }
        $request->setUri("https://www.site.test{$base}{$path}");
        $request->setMethod(Request::METHOD_POST);
        $request->setPost(new Parameters($post));
        foreach ($headers as $name => $value) {
            $request->getHeaders()->addHeaderLine($name, $value);
        }

        $application  = $this->application();
        $this->events = new EventManager();
        $this->listener()->attach($this->events);

        $event        = new MvcEvent(MvcEvent::EVENT_ROUTE);
        $this->routes = $this->router();
        $event->setApplication($application)->setRequest($request)->setRouter($this->routes);
        $event->setTarget($application);
        $this->events->triggerEvent($event);

        return $event;
    }

    private function router(): TreeRouteStack
    {
        $router = new TreeRouteStack();
        $router->addRoute('spa', Literal::factory([
            'route'    => '/spa',
            'defaults' => ['controller' => 'PageController'],
        ]));

        return $router;
    }
}
