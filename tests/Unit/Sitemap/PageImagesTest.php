<?php

declare(strict_types=1);

namespace Contenir\Seo\Laminas\Mvc\Tests\Unit\Sitemap;

use Contenir\Resource\Core\Entity\AbstractResourceEntity;
use Contenir\Resource\Core\Metadata\PageMetadataBuilder;
use Contenir\Resource\Core\ResourceManagerInterface;
use Contenir\Seo\Laminas\Mvc\Sitemap\PageImages;
use Contenir\Seo\Laminas\Mvc\Tests\TestAsset\ImagedProject;
use Contenir\Seo\Sitemap\Page;
use DateTimeImmutable;
use Laminas\Router\Http\TreeRouteStack;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('unit')]
final class PageImagesTest extends TestCase
{
    /**
     * @return array<string, array{int|string}>
     */
    public static function idProvider(): array
    {
        return ['a number' => [4], 'text' => ['4']];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function noRecordProvider(): array
    {
        return [
            'a page at another host'      => ['https://other.example.test/work/house'],
            'an address without a path'   => ['?page=2'],
            'a path no route matches'     => ['/missing'],
            'a route without a record'    => ['/about'],
            'record keys that are no map' => ['/plain'],
            'record keys without an id'   => ['/keyless'],
            'an id of another kind'       => ['/odd'],
        ];
    }

    private static function project(?string $image): ImagedProject
    {
        $project        = new ImagedProject();
        $project->image = $image;

        return $project;
    }

    private static function router(int|string $id = 4): TreeRouteStack
    {
        $router = new TreeRouteStack();
        foreach ([
            'house'   => ['/work/house', ['resource_id' => [AbstractResourceEntity::PRIMARY_KEY => $id]]],
            'about'   => ['/about', []],
            'plain'   => ['/plain', ['resource_id' => 4]],
            'keyless' => ['/keyless', ['resource_id' => []]],
            'odd'     => ['/odd', ['resource_id' => [AbstractResourceEntity::PRIMARY_KEY => 4.5]]],
        ] as $name => [$route, $defaults]) {
            $router->addRoute($name, ['type' => 'literal', 'options' => ['route' => $route, 'defaults' => $defaults]]);
        }

        return $router;
    }

    #[Test]
    #[DataProvider('idProvider')]
    public function aPageListsItsRecordsShareImageAtTheSitesAddress(int|string $id): void
    {
        $modified = new DateTimeImmutable('2026-11-05T09:00:00+00:00');
        $page     = new Page('/work/house', $modified, robots: 'noindex', workflow: 'page');

        static::assertEquals(
            new Page('/work/house', $modified, ['https://www.example.test/asset/house.jpg'], 'noindex', 'page'),
            $this->images(self::project('/asset/house.jpg'), $id)->add($page),
        );
    }

    #[Test]
    public function aPageWhoseRecordHasNoImageIsAsItIs(): void
    {
        $page = new Page('/work/house', images: ['/own.jpg']);

        static::assertSame($page, $this->images(self::project(null))->add($page));
    }

    #[Test]
    public function aPageWhoseRecordIsNotPublishedIsAsItIs(): void
    {
        $page = new Page('/work/house');

        static::assertSame($page, $this->images(null)->add($page));
    }

    #[Test]
    #[DataProvider('noRecordProvider')]
    public function aPageWithoutARecordIsAsItIs(string $url): void
    {
        $page = new Page($url);

        static::assertSame($page, $this->images(self::project('/asset/house.jpg'))->add($page));
    }

    private function images(?AbstractResourceEntity $record, int|string $id = 4): PageImages
    {
        $resources = $this->createStub(ResourceManagerInterface::class);
        $resources->method('findActive')
            ->willReturnCallback(static fn(int|string $asked): ?AbstractResourceEntity => $asked === $id
                ? $record
                : null);

        return new PageImages($resources, new PageMetadataBuilder(), self::router($id), 'https://www.example.test');
    }
}
