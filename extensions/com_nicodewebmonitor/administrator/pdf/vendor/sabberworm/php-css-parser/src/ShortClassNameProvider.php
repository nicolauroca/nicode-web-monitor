<?php
/** Modified by Nicode Web Monitor, 2026-12-13: isolated namespace build. See THIRD-PARTY-NOTICES.txt. */

declare(strict_types=1);

namespace Nicode\WebMonitor\PdfVendor\Sabberworm\CSS;

/**
 * Provides a method to obtain the short name of the instantiated class (i.e. without namespace prefix).
 *
 * @internal
 */
trait ShortClassNameProvider
{
    /**
     * @return non-empty-string
     */
    private function getShortClassName(): string
    {
        return (new \ReflectionClass($this))->getShortName();
    }
}
