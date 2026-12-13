<?php
/** Modified by Nicode Web Monitor, 2026-12-13: isolated namespace build. See THIRD-PARTY-NOTICES.txt. */

declare(strict_types=1);

namespace Nicode\WebMonitor\PdfVendor\Sabberworm\CSS\CSSList;

use Nicode\WebMonitor\PdfVendor\Sabberworm\CSS\Comment\Commentable;
use Nicode\WebMonitor\PdfVendor\Sabberworm\CSS\Renderable;

/**
 * Represents anything that can be in the `$contents` of a `CSSList`.
 *
 * The interface does not define any methods to implement.
 * It's purpose is to allow a single type to be specified for `CSSList::$contents` and manipulation methods thereof.
 * It extends `Commentable` and `Renderable` because all `CSSListItem`s are both.
 * This allows implementations to call methods from those interfaces without any additional type checks.
 */
interface CSSListItem extends Commentable, Renderable {}
