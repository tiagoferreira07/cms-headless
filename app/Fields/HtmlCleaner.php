<?php

namespace App\Fields;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Removes scripts, event handlers and unsafe links from HTML that editors write,
 * so a frontend can render rich text without opening an XSS hole.
 */
final class HtmlCleaner
{
    private HtmlSanitizer $sanitizer;

    public function __construct()
    {
        $this->sanitizer = new HtmlSanitizer(
            (new HtmlSanitizerConfig)
                ->allowSafeElements()
                ->allowLinkSchemes(['https', 'http', 'mailto', 'tel'])
                ->allowMediaSchemes(['https', 'http'])
                ->allowRelativeLinks()
                ->allowRelativeMedias()
                ->withMaxInputLength(200000)
        );
    }

    public function clean(string $html): string
    {
        return $this->sanitizer->sanitize($html);
    }

    /** Clean every string inside a nested array (used for blocks). */
    public function cleanStrings(mixed $value): mixed
    {
        if (is_string($value)) {
            return $this->clean($value);
        }

        if (is_array($value)) {
            return array_map(fn ($item) => $this->cleanStrings($item), $value);
        }

        return $value;
    }
}
