<?php

namespace App\Support\Html;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Cleans HTML from the rich-text editor before it is stored or shown.
 * Keeps formatting, links, images and YouTube embeds; removes scripts,
 * event handlers, javascript: URLs and anything else not on the allowlist.
 */
class RichText
{
    private static ?HtmlSanitizer $sanitizer = null;

    public static function sanitize(?string $html): string
    {
        if ($html === null || $html === '') {
            return '';
        }

        return self::sanitizer()->sanitize($html);
    }

    private static function sanitizer(): HtmlSanitizer
    {
        return self::$sanitizer ??= new HtmlSanitizer(
            (new HtmlSanitizerConfig())
                ->allowSafeElements()
                ->allowLinkSchemes(['http', 'https', 'mailto', 'tel'])
                ->allowRelativeLinks()
                ->allowMediaSchemes(['http', 'https'])
                ->allowRelativeMedias()
                ->forceAttribute('a', 'rel', 'noopener noreferrer nofollow')
                ->allowElement('div', ['class', 'data-youtube-video'])
                ->allowElement('iframe', [
                    'src', 'width', 'height', 'frameborder',
                    'allow', 'allowfullscreen', 'title',
                ])
                ->withAttributeSanitizer(new YoutubeEmbedSrcSanitizer())
                ->withMaxInputLength(500_000)
        );
    }
}
