<?php
/** Modified by Nicode Web Monitor, 2026-12-13: isolated namespace build. See THIRD-PARTY-NOTICES.txt. */

declare(strict_types=1);

namespace Nicode\WebMonitor\PdfVendor\Sabberworm\CSS\Property;

use Nicode\WebMonitor\PdfVendor\Sabberworm\CSS\CSSList\CSSListItem;

/**
 * Note that `CSSListItem` extends both `Commentable` and `Renderable`,
 * so concrete classes implementing this interface must also implement those.
 */
interface AtRule extends CSSListItem
{
    /**
     * Since there are more set rules than block rules,
     * we’re whitelisting the block rules and have anything else be treated as a set rule.
     *
     * @internal since 8.5.2
     */
    public const BLOCK_RULES = [
        'media',
        'document',
        'supports',
        'region-style',
        'font-feature-values',
        'container',
        'layer',
        'scope',
        'starting-style',
    ];

    /**
     * @return non-empty-string
     */
    public function atRuleName(): string;
}
