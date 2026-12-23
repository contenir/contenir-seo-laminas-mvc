<?php

declare(strict_types=1);

namespace Contenir\Seo\Laminas\Mvc\Tests\Integration;

use Contenir\Resource\Core\Entity\AbstractResourceEntity;
use Contenir\Resource\Core\Metadata\PageMetadataBuilder;
use Contenir\Resource\Core\ResourceManagerInterface;
use Contenir\Seo\Laminas\Mvc\Factory\SitemapControllerFactory;
use Contenir\Seo\Laminas\Mvc\Tests\TestAsset\ImagedProject;
use Contenir\Seo\Laminas\Mvc\Tests\Trait\SitemapApplicationTrait;
use Contenir\Seo\SeoConfig;
use Contenir\Seo\SiteUrl;
use Laminas\Http\Response;
use Laminas\Router\Http\TreeRouteStack;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function array_diff_key;
use function array_flip;
use function str_contains;

#[Group('integration')]
#[Group('sitemap')]
final class SitemapImagesTest extends TestCase
{
    use SitemapApplicationTrait;

    private const string NAVIGATION_IMAGE = '<image:loc>https://www.example.com/img/team.jpg</image:loc>';

    private const string RECORD_IMAGE = '<image:loc>https://www.example.com/asset/about.jpg</image:loc>';

    /**
     * @return array<string, array{bool, array<string, mixed>, list<string>}>
     */
    public static function unlistedImages(): array
    {
        return [
            'records are switched off'              => [false, [], []],
            'the site turns the sitemap images off' => [
                true,
                ['config' => ['contenir_seo' => ['sitemap_images' => false, 'sitemap_sources' => ['news']]]],
                [],
            ],
            'the site has no resource manager'      => [true, [], [ResourceManagerInterface::class]],
            'the site has no router'                => [true, [], ['Router']],
        ];
    }

    private static function record(): ImagedProject
    {
        $project        = new ImagedProject();
        $project->image = '/asset/about.jpg';

        return $project;
    }

    /**
     * @param array<string, mixed> $extra
     * @param list<string>         $without
     */
    #[Test]
    #[DataProvider('unlistedImages')]
    public function aPageKeepsItsOwnImageWhere(bool $records, array $extra, array $without): void
    {
        $sitemap = $this->sitemap($records, $extra, $without);

        static::assertSame(
            [false, true],
            [str_contains($sitemap, self::RECORD_IMAGE), str_contains($sitemap, self::NAVIGATION_IMAGE)],
        );
    }

    #[Test]
    public function aPageListsItsRecordsShareImageInPlaceOfItsOwn(): void
    {
        $sitemap = $this->sitemap(true);

        static::assertSame(
            [true, false],
            [str_contains($sitemap, self::RECORD_IMAGE), str_contains($sitemap, self::NAVIGATION_IMAGE)],
        );
    }

    /**
     * @param array<string, mixed> $extra
     * @param list<string>         $without Services the site lacks
     */
    private function sitemap(bool $records, array $extra = [], array $without = []): string
    {
        $resources = $this->createStub(ResourceManagerInterface::class);
        $resources->method('findActive')->willReturn(self::record());
        $router = new TreeRouteStack();
        $router->addRoute('about', [
            'type'    => 'literal',
            'options' => [
                'route'    => '/about',
                'defaults' => ['resource_id' => [AbstractResourceEntity::PRIMARY_KEY => 4]],
            ],
        ]);
        $services = array_diff_key(
            [
                ResourceManagerInterface::class => $resources,
                PageMetadataBuilder::class      => new PageMetadataBuilder(),
                'Router'                        => $router,
                ...$extra,
            ],
            array_flip($without),
        );
        $config = new SeoConfig(
            site: new SiteUrl('https://www.example.com'),
            records: $records,
        );

        $response = $this->dispatchTo(
            (new SitemapControllerFactory())(self::services($config, $services)),
            'https://www.example.com/sitemap.xml',
        )
            ->getResponse();
        self::assertInstanceOf(Response::class, $response);

        return $response->getContent();
    }
}
