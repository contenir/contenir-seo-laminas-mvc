<?php

declare(strict_types=1);

namespace Contenir\Seo\Laminas\Mvc\Tests\Unit\Inspect;

use Contenir\Seo\Laminas\Mvc\Inspect\InspectResponse;
use Laminas\Http\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('unit')]
final class InspectResponseTest extends TestCase
{
    /**
     * @return array<string, array{list<array{string, string}>, ?string}>
     */
    public static function headerProvider(): array
    {
        return [
            'none'                  => [[['Content-Type', 'text/html']], null],
            'one'                   => [[['X-Robots-Tag', 'noindex, follow']], 'noindex, follow'],
            'more than one'         => [
                [
                    ['X-Robots-Tag', 'noindex'],
                    ['X-Robots-Tag', 'follow'],
                ],
                'noindex, follow',
            ],
            'named in another case' => [[['x-robots-tag', 'noindex']], 'noindex'],
            'among other headers'   => [
                [
                    ['Content-Type', 'text/html'],
                    ['X-Robots-Tag', 'noindex'],
                ],
                'noindex',
            ],
        ];
    }

    #[Test]
    public function answersInJsonThatIsNeverStoredOrIndexed(): void
    {
        $response = InspectResponse::json(400, ['error' => 'No preview was sent.']);

        static::assertSame(
            [400, 'application/json', 'no-store', 'noindex', '{"error":"No preview was sent."}'],
            [
                $response->getStatusCode(),
                $response->getHeaders()->get('Content-Type')?->getFieldValue(),
                $response->getHeaders()->get('Cache-Control')?->getFieldValue(),
                $response->getHeaders()->get('X-Robots-Tag')?->getFieldValue(),
                $response->getContent(),
            ],
        );
    }

    /**
     * @param list<array{string, string}> $lines
     */
    #[Test]
    #[DataProvider('headerProvider')]
    public function readsTheRobotsHeadersAPageWasSentWith(array $lines, ?string $expected): void
    {
        $page = new Response();
        foreach ($lines as [$name, $value]) {
            $page->getHeaders()->addHeaderLine($name, $value);
        }

        static::assertSame($expected, InspectResponse::robotsHeader($page));
    }

    #[Test]
    public function writesAddressesAndTextWithoutEscapingThem(): void
    {
        static::assertSame(
            '{"url":"https://site.test/a","title":"Café"}',
            InspectResponse::json(200, ['url' => 'https://site.test/a', 'title' => 'Café'])->getContent(),
        );
    }
}
