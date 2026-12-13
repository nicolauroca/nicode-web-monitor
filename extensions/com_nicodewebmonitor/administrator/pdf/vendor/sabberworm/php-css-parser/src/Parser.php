<?php
/** Modified by Nicode Web Monitor, 2026-12-13: isolated namespace build. See THIRD-PARTY-NOTICES.txt. */

declare(strict_types=1);

namespace Nicode\WebMonitor\PdfVendor\Sabberworm\CSS;

use Nicode\WebMonitor\PdfVendor\Sabberworm\CSS\CSSList\Document;
use Nicode\WebMonitor\PdfVendor\Sabberworm\CSS\Parsing\ParserState;
use Nicode\WebMonitor\PdfVendor\Sabberworm\CSS\Parsing\SourceException;

/**
 * This class parses CSS from text into a data structure.
 */
class Parser
{
    /**
     * @var ParserState
     */
    private $parserState;

    /**
     * @param string $text the complete CSS as text (i.e., usually the contents of a CSS file)
     * @param int<1, max> $lineNumber the line number (starting from 1, not from 0)
     */
    public function __construct(string $text, ?Settings $parserSettings = null, int $lineNumber = 1)
    {
        if ($parserSettings === null) {
            $parserSettings = Settings::create();
        }
        $this->parserState = new ParserState($text, $parserSettings, $lineNumber);
    }

    /**
     * Parses the CSS provided to the constructor and creates a `Document` from it.
     *
     * @throws SourceException
     */
    public function parse(): Document
    {
        return Document::parse($this->parserState);
    }
}
