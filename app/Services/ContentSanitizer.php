<?php

namespace App\Services;

use DOMDocument;

class ContentSanitizer
{
    /** @var list<string> */
    private const ALLOWED_TAGS = ['p', 'br', 'strong', 'em', 'u', 's', 'ul', 'ol', 'li', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'pre', 'code', 'a', 'img', 'figure', 'table', 'thead', 'tbody', 'tr', 'th', 'td', 'hr', 'span'];

    /** @return list<string> */
    private const ALLOWED_ATTRIBUTES = ['href', 'src', 'alt', 'title', 'target', 'rel', 'colspan', 'rowspan', 'dir', 'style', 'data-gallery-id', 'data-gallery-display', 'data-media-id'];

    public function sanitize(string $html): string
    {
        if ($html === '') {
            return '';
        }
        if (! $this->hasDomSupport()) {
            throw new ContentSanitizationException('HTML content cannot be saved safely because the DOM sanitizer is unavailable.');
        }

        $document = $this->createDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            if (! $this->loadDocument($document, $html)) {
                throw new ContentSanitizationException('HTML content could not be parsed safely.');
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $root = $document->getElementsByTagName('div')->item(0);
        if (! $root) {
            throw new ContentSanitizationException('HTML content could not be sanitized safely.');
        }

        $this->sanitizeChildren($root);

        $result = '';
        foreach ($root->childNodes as $child) {
            $result .= $document->saveHTML($child);
        }

        return trim($result);
    }

    protected function hasDomSupport(): bool
    {
        return class_exists(DOMDocument::class)
            && function_exists('libxml_use_internal_errors')
            && defined('LIBXML_HTML_NOIMPLIED')
            && defined('LIBXML_HTML_NODEFDTD')
            && defined('LIBXML_NONET');
    }

    protected function createDocument(): DOMDocument
    {
        return new DOMDocument('1.0', 'UTF-8');
    }

    protected function loadDocument(DOMDocument $document, string $html): bool
    {
        return $document->loadHTML('<?xml encoding="utf-8"?><div>'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
    }

    private function sanitizeChildren(\DOMNode $parent): void
    {
        foreach (iterator_to_array($parent->childNodes) as $child) {
            if ($child instanceof \DOMComment) {
                $parent->removeChild($child);

                continue;
            }
            if (! $child instanceof \DOMElement) {
                continue;
            }
            $tag = strtolower($child->tagName);
            if (! in_array($tag, self::ALLOWED_TAGS, true)) {
                if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'textarea', 'button'], true)) {
                    $parent->removeChild($child);

                    continue;
                }
                // Sanitize descendants before unwrapping an unknown container.
                // Otherwise a nested script/event handler could be moved to the
                // parent and escape the current traversal.
                $this->sanitizeChildren($child);
                while ($child->firstChild) {
                    $parent->insertBefore($child->firstChild, $child);
                }
                $parent->removeChild($child);

                continue;
            }
            foreach (iterator_to_array($child->attributes) as $attribute) {
                $name = strtolower($attribute->name);
                if (str_starts_with($name, 'on') || ! in_array($name, self::ALLOWED_ATTRIBUTES, true)) {
                    $child->removeAttribute($attribute->name);

                    continue;
                }
                if (in_array($name, ['data-gallery-id', 'data-media-id'], true) && preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/i', $attribute->value) !== 1) {
                    $child->removeAttribute($attribute->name);

                    continue;
                }
                if ($name === 'data-gallery-display' && ! in_array($attribute->value, ['grid', 'slider'], true)) {
                    $child->removeAttribute($attribute->name);

                    continue;
                }
                if (in_array($name, ['href', 'src'], true) && ! $this->isSafeUrl($attribute->value)) {
                    $child->removeAttribute($attribute->name);

                    continue;
                }
                if ($name === 'dir' && ! in_array(strtolower($attribute->value), ['rtl', 'ltr', 'auto'], true)) {
                    $child->removeAttribute($attribute->name);

                    continue;
                }
                if ($name === 'style') {
                    $safeStyle = $this->sanitizeStyle($attribute->value);
                    if ($safeStyle === '') {
                        $child->removeAttribute($attribute->name);
                    } else {
                        $child->setAttribute($attribute->name, $safeStyle);
                    }
                }
            }
            if ($tag === 'a' && $child->getAttribute('target') === '_blank') {
                $child->setAttribute('rel', 'noopener noreferrer');
            }
            $this->sanitizeChildren($child);
        }
    }

    private function sanitizeStyle(string $style): string
    {
        $safe = [];
        foreach (explode(';', $style) as $declaration) {
            $parts = explode(':', $declaration, 2);
            if (count($parts) !== 2) {
                continue;
            }
            [$property, $value] = array_map('trim', $parts);
            $property = strtolower($property);
            $value = strtolower($value);
            if ($property === 'text-align' && in_array($value, ['left', 'right', 'center', 'justify'], true)) {
                $safe[] = 'text-align: '.$value;
            } elseif ($property === 'color' && preg_match('/^#(?:[0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/', $value) === 1) {
                $safe[] = 'color: '.$value;
            }
        }

        return implode('; ', $safe);
    }

    private function isSafeUrl(string $url): bool
    {
        $trimmed = trim($url);
        if ($trimmed === '' || str_starts_with($trimmed, '#') || str_starts_with($trimmed, '/') || str_starts_with($trimmed, './')) {
            return true;
        }
        $scheme = strtolower((string) parse_url($trimmed, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https', 'mailto'], true);
    }
}
