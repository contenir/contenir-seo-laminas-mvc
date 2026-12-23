<?php

declare(strict_types=1);

namespace Contenir\Seo\Laminas\Mvc\Tests\TestAsset;

use Contenir\Preview\PreviewConfig;
use Contenir\Preview\PreviewContext;
use Contenir\Preview\PreviewEntry;
use Contenir\Preview\PreviewRecord;
use Contenir\Preview\Resolver\PathResolver;
use Contenir\Preview\Resolver\ResolverRegistry;
use Contenir\Preview\Token\TokenSigner;
use Contenir\Preview\Token\TokenVerifier;
use Contenir\SiteToken\Replay\InMemoryReplayGuard;

/**
 * The configuration a test site and its CMS agree on, the entry that opens a token with it, and tokens signed with it.
 */
final class Previews
{
    public const string SHARED = 'a-secret-of-at-least-thirty-two-bytes!!';

    public const string HOME = 'site.page.home';

    public const string RESOURCE = 'site.page.resource';

    public static function config(): PreviewConfig
    {
        return new PreviewConfig('https://admin.site.test', 'https://www.site.test', ['k1' => self::SHARED], 'k1');
    }

    public static function entry(?PreviewContext $context = null): PreviewEntry
    {
        $clock   = new FrozenClock();
        $context ??= new PreviewContext();

        return new PreviewEntry(
            new TokenVerifier(self::config(), $clock, new InMemoryReplayGuard($clock)),
            new ResolverRegistry([self::HOME => new PathResolver(), self::RESOURCE => new HandlerResolver()]),
            $context,
        );
    }

    public static function token(string $section = self::HOME): string
    {
        return (new TokenSigner(self::config(), new FrozenClock()))->sign(
            new PreviewRecord($section, ['resource_id' => '7'], ['slug' => 'spa', 'title' => 'Edited title']),
            '12',
        );
    }
}
