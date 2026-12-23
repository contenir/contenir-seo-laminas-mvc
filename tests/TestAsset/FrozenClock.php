<?php

declare(strict_types=1);

namespace Contenir\Seo\Laminas\Mvc\Tests\TestAsset;

use DateTimeImmutable;
use Override;
use Psr\Clock\ClockInterface;

/**
 * A clock stopped at one instant.
 */
final class FrozenClock implements ClockInterface
{
    public const int AT = 1_792_236_000;

    #[Override]
    public function now(): DateTimeImmutable
    {
        return (new DateTimeImmutable())->setTimestamp(self::AT);
    }
}
