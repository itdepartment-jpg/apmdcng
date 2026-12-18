<?php

namespace Tests\Unit;

use App\Support\Html\RichText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RichTextTest extends TestCase
{
    public static function dangerousHtml(): array
    {
        return [
            'script tag' => ['<p>a</p><script>alert(1)</script>', '<script'],
            'event handler' => ['<img src="/x.png" onerror="alert(1)">', 'onerror'],
            'javascript link' => ['<a href="javascript:alert(1)">x</a>', 'javascript:'],
            'svg onload' => ['<svg onload="alert(1)"></svg>', 'onload'],
            'foreign iframe' => ['<iframe src="https://evil.example/x"></iframe>', 'evil.example'],
            'data iframe' => ['<iframe src="data:text/html,<script>alert(1)</script>"></iframe>', 'data:'],
            'style tag' => ['<style>body{display:none}</style>', '<style'],
        ];
    }

    #[DataProvider('dangerousHtml')]
    public function test_it_removes_dangerous_markup(string $html, string $forbidden): void
    {
        $this->assertStringNotContainsStringIgnoringCase($forbidden, RichText::sanitize($html));
    }

    public function test_it_keeps_editor_formatting(): void
    {
        $html = '<h2>Title</h2><p><strong>b</strong> <em>i</em> <u>u</u></p>'
            .'<ul><li>one</li></ul><blockquote>q</blockquote>'
            .'<p><a href="https://apmdcng.com/about">link</a></p>'
            .'<img src="/storage/blog/a.jpg" alt="a">';

        $clean = RichText::sanitize($html);

        foreach (['<h2>Title</h2>', '<strong>b</strong>', '<em>i</em>', '<u>u</u>', '<li>one</li>',
            '<blockquote>q</blockquote>', 'href="https://apmdcng.com/about"', 'src="/storage/blog/a.jpg"'] as $expected) {
            $this->assertStringContainsString($expected, $clean);
        }
    }

    public function test_it_keeps_youtube_embeds(): void
    {
        $clean = RichText::sanitize(
            '<div data-youtube-video><iframe src="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ" allowfullscreen="true"></iframe></div>'
        );

        $this->assertStringContainsString('src="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ"', $clean);
    }

    public function test_it_handles_empty_input(): void
    {
        $this->assertSame('', RichText::sanitize(null));
        $this->assertSame('', RichText::sanitize(''));
    }
}
