<?php

declare(strict_types=1);

namespace Contenir\Seo\Laminas\Mvc\Tests\Unit\Factory;

use Contenir\Seo\Laminas\Mvc\Factory\Options;
use Contenir\Seo\Laminas\Mvc\Tests\TestAsset\ArrayContainer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('unit')]
final class OptionsTest extends TestCase
{
    /**
     * @return array<string, array{mixed, list<string>}>
     */
    public static function stringsProvider(): array
    {
        return [
            'a list'                        => [['a', 'b'], ['a', 'b']],
            'a list with what is no string' => [['a', 3, '', null, 'b'], ['a', 'b']],
            'a string'                      => ['a', ['fallback']],
            'nothing'                       => [null, ['fallback']],
        ];
    }

    #[Test]
    #[DataProvider('stringsProvider')]
    public function readsAnOptionAsItsNonEmptyStrings(mixed $value, array $expected): void
    {
        $options = Options::fromContainer(new ArrayContainer(['config' => ['contenir_seo' => ['names' => $value]]]));

        static::assertSame($expected, $options->strings('names', ['fallback']));
    }
}
