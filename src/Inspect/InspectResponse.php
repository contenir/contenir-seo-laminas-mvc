<?php

declare(strict_types=1);

namespace Contenir\Seo\Laminas\Mvc\Inspect;

use Laminas\Http\Header\HeaderInterface;
use Laminas\Http\Response;

use function implode;
use function json_encode;
use function strcasecmp;

use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * The parts of the SEO check's answer that are the HTTP response's: the JSON itself, never stored and never indexed,
 * and the X-Robots-Tag a page was sent with.
 *
 * @internal
 */
final class InspectResponse
{
    /**
     * @param array<string, mixed> $body
     */
    public static function json(int $status, array $body): Response
    {
        $response = new Response();
        $response->setStatusCode($status);
        $response->setContent((string) json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $headers = $response->getHeaders();
        $headers->addHeaderLine('Content-Type', 'application/json');
        $headers->addHeaderLine('Cache-Control', 'no-store');
        $headers->addHeaderLine('X-Robots-Tag', 'noindex');

        return $response;
    }

    /**
     * What the page's X-Robots-Tag headers hold, joined as a PSR-7 response joins them, or null when it has none.
     */
    public static function robotsHeader(Response $page): ?string
    {
        $values = [];
        /** @var mixed $header */
        foreach ($page->getHeaders() as $header) {
            if (! $header instanceof HeaderInterface || 0 !== strcasecmp($header->getFieldName(), 'X-Robots-Tag')) {
                continue;
            }
            $values[] = $header->getFieldValue();
        }

        return [] === $values ? null : implode(', ', $values);
    }
}
