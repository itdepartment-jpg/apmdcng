<?php

namespace App\Support\Html;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * Only lets an <iframe> load a YouTube embed, which is what the rich-text
 * editor's YouTube extension produces. Any other iframe source is dropped.
 */
class YoutubeEmbedSrcSanitizer implements AttributeSanitizerInterface
{
    private const PATTERN = '#^https://(www\.)?(youtube\.com|youtube-nocookie\.com)/embed/[\w-]+([?][\w=&;.%-]*)?$#i';

    public function getSupportedElements(): ?array
    {
        return ['iframe'];
    }

    public function getSupportedAttributes(): ?array
    {
        return ['src'];
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        return preg_match(self::PATTERN, trim($value)) ? $value : null;
    }
}
