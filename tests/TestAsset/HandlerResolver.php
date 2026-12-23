<?php

declare(strict_types=1);

namespace Contenir\Seo\Laminas\Mvc\Tests\TestAsset;

use Contenir\Preview\PreviewRecord;
use Contenir\Preview\Resolver\PreviewResolverInterface;
use Contenir\Preview\Resolver\PreviewTarget;
use Override;

/**
 * Previews a page at a controller, without routing, as a workflow site's resolver does.
 */
final class HandlerResolver implements PreviewResolverInterface
{
    public const string CONTROLLER = 'DraftController';

    #[Override]
    public function resolve(PreviewRecord $record): PreviewTarget
    {
        return PreviewTarget::handler(self::CONTROLLER, ['action' => 'index', 'resource_id' => $record->keys]);
    }
}
