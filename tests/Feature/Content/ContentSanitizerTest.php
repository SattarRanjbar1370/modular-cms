<?php

namespace Tests\Feature\Content;

use App\Services\ContentSanitizationException;
use App\Services\ContentSanitizer;
use Tests\TestCase;

class ContentSanitizerTest extends TestCase
{
    public function test_event_handlers_and_dangerous_urls_are_removed(): void
    {
        $html = '<p onclick="alert(1)">Safe</p><a href="javascript:alert(2)" onmouseover="alert(3)">link</a><img src="data:text/html;base64,abc" onerror="alert(4)"><script>alert(5)</script>';
        $sanitized = app(ContentSanitizer::class)->sanitize($html);

        $this->assertStringContainsString('Safe', $sanitized);
        $this->assertStringNotContainsString('onclick', $sanitized);
        $this->assertStringNotContainsString('onmouseover', $sanitized);
        $this->assertStringNotContainsString('onerror', $sanitized);
        $this->assertStringNotContainsString('javascript:', $sanitized);
        $this->assertStringNotContainsString('data:text/html', $sanitized);
        $this->assertStringNotContainsString('<script', $sanitized);
    }

    public function test_malformed_html_is_normalized_without_preserving_active_content(): void
    {
        $sanitized = app(ContentSanitizer::class)->sanitize('<p><strong>Unclosed<script>alert(1)</script>');

        $this->assertStringContainsString('Unclosed', $sanitized);
        $this->assertStringNotContainsString('<script', $sanitized);
        $this->assertStringNotContainsString('alert(1)', $sanitized);
    }

    public function test_nested_unknown_containers_are_sanitized_before_their_children_are_unwrapped(): void
    {
        $sanitized = app(ContentSanitizer::class)->sanitize('<svg><g><script>alert(1)</script><a href="javascript:alert(2)" onclick="alert(3)">safe</a></g></svg>');

        $this->assertStringContainsString('safe', $sanitized);
        $this->assertStringNotContainsString('<script', $sanitized);
        $this->assertStringNotContainsString('alert(1)', $sanitized);
        $this->assertStringNotContainsString('javascript:', $sanitized);
        $this->assertStringNotContainsString('onclick', $sanitized);
    }

    public function test_missing_dom_support_is_a_controlled_rejection(): void
    {
        $sanitizer = new class extends ContentSanitizer
        {
            protected function hasDomSupport(): bool
            {
                return false;
            }
        };

        $this->expectException(ContentSanitizationException::class);
        $sanitizer->sanitize('<p>unsafe fallback</p>');
    }

    public function test_parser_failure_is_a_controlled_rejection(): void
    {
        $sanitizer = new class extends ContentSanitizer
        {
            protected function loadDocument(\DOMDocument $document, string $html): bool
            {
                return false;
            }
        };

        $this->expectException(ContentSanitizationException::class);
        $sanitizer->sanitize('<p>invalid parser result</p>');
    }

    public function test_editor_direction_color_and_alignment_are_preserved_with_a_strict_style_allowlist(): void
    {
        $sanitized = app(ContentSanitizer::class)->sanitize('<p dir="rtl" style="text-align: center; color: #14d6c3; position: fixed; background-image: url(javascript:alert(1))">امن</p>');

        $this->assertStringContainsString('dir="rtl"', $sanitized);
        $this->assertStringContainsString('text-align: center', $sanitized);
        $this->assertStringContainsString('color: #14d6c3', $sanitized);
        $this->assertStringNotContainsString('position', $sanitized);
        $this->assertStringNotContainsString('background', $sanitized);
        $this->assertStringNotContainsString('javascript:', $sanitized);
    }

    public function test_invalid_direction_and_non_hex_color_are_removed(): void
    {
        $sanitized = app(ContentSanitizer::class)->sanitize('<p dir="sideways" style="color: red; text-align: expression(alert(1))">امن</p>');

        $this->assertStringNotContainsString('dir=', $sanitized);
        $this->assertStringNotContainsString('style=', $sanitized);
        $this->assertStringNotContainsString('expression', $sanitized);
    }

    public function test_gallery_and_media_reference_attributes_are_preserved_only_for_valid_uuids(): void
    {
        $gallery = '11111111-1111-4111-8111-111111111111';
        $media = '22222222-2222-4222-8222-222222222222';
        $sanitized = app(ContentSanitizer::class)->sanitize('<figure data-gallery-id="'.$gallery.'" data-gallery-display="grid"><img data-media-id="'.$media.'" src="/media/'.$media.'"></figure><figure data-gallery-id="bad" data-gallery-display="evil"></figure>');

        $this->assertStringContainsString('data-gallery-id="'.$gallery.'"', $sanitized);
        $this->assertStringContainsString('data-gallery-display="grid"', $sanitized);
        $this->assertStringContainsString('data-media-id="'.$media.'"', $sanitized);
        $this->assertStringNotContainsString('data-gallery-id="bad"', $sanitized);
        $this->assertStringNotContainsString('data-gallery-display="evil"', $sanitized);
    }
}
